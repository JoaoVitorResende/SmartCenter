# SmartCenter

![Laravel](https://img.shields.io/badge/Laravel-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)
![Angular](https://img.shields.io/badge/Angular-DD0031?style=for-the-badge&logo=angular&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-4169E1?style=for-the-badge&logo=postgresql&logoColor=white)
![RabbitMQ](https://img.shields.io/badge/RabbitMQ-FF6600?style=for-the-badge&logo=rabbitmq&logoColor=white)
![Redis](https://img.shields.io/badge/Redis-DC382D?style=for-the-badge&logo=redis&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-2496ED?style=for-the-badge&logo=docker&logoColor=white)
![Prometheus](https://img.shields.io/badge/Prometheus-E6522C?style=for-the-badge&logo=prometheus&logoColor=white)
![Grafana](https://img.shields.io/badge/Grafana-F46800?style=for-the-badge&logo=grafana&logoColor=white)
![GitHub Actions](https://img.shields.io/badge/GitHub_Actions-2088FF?style=for-the-badge&logo=githubactions&logoColor=white)

[![CI](https://github.com/JoaoVitorResende/SmartCenter/actions/workflows/ci.yml/badge.svg)](https://github.com/JoaoVitorResende/SmartCenter/actions/workflows/ci.yml)

Customer service platform built with **PHP / Laravel** as a **modular monolith**, with asynchronous processing via **RabbitMQ**, real time with **Laravel Reverb**, and request classification by a local AI (**Ollama**). The whole stack runs with Docker Compose, with optional metrics, logs and dashboards (**Prometheus**, **Loki** and **Grafana**) and continuous integration on **GitHub Actions**.

The AI only classifies and routes. It does not answer users or resolve requests: after routing, the service is handled by human operators.

## Repository structure

| Folder | Content |
|---|---|
| `/` | Laravel API, workers, Reverb and business modules |
| `frontend/` | Angular: login, user chat and operator panel |
| `observability/` | Prometheus, Grafana, Loki, Alloy and RabbitMQ plugin configuration |
| `.github/workflows/` | Continuous integration pipeline |

## Architecture

```mermaid
flowchart LR
    Angular["Angular<br/><small>chat and operator panel</small>"]

    subgraph Laravel["Laravel (modular monolith)"]
        Api["Laravel API<br/><small>Sanctum, rules, persistence</small>"]
        Reverb["Laravel Reverb<br/><small>real-time events</small>"]
        Worker["Queue Worker<br/><small>ClassifyMessageJob</small>"]
    end

    Pg[("PostgreSQL<br/><small>messages, tickets, history</small>")]
    Redis[("Redis<br/><small>Reverb scaling</small>")]

    subgraph Async["Messaging"]
        Rabbit["RabbitMQ<br/><small>default queue + DLQ</small>"]
    end

    Ollama["Ollama<br/><small>llama3.2:3b</small>"]

    Angular --> Api
    Angular <-. WebSocket .-> Reverb

    Api --> Pg
    Api -.-> Rabbit
    Api -.-> Reverb
    Reverb --- Redis
    Rabbit -.-> Worker
    Worker --> Ollama
    Worker --> Pg
    Worker -.-> Reverb
```

**Legend:** solid arrows = synchronous calls; dashed = asynchronous (Jobs and events) or WebSocket.

The observability stack is described in its own [section](#observability).

## Components

**Angular** - front-end. Authenticates with a Bearer token (Sanctum), consumes the API and listens to private channels via Laravel Echo. Login redirects by role: customers go to the chat, operators go to the ticket panel.

**Laravel API** - authentication, validation, business rules and persistence. Saves the message, dispatches the Job and the event, and acknowledges receipt without waiting for the AI. It also exposes application metrics at `GET /metrics`.

**Laravel Reverb** - delivers events over WebSocket on private channels (`conversations.{id}` for customers and operators in a conversation, `departments.{id}` for department panels), authorized per user.

**Redis** - shares state between Reverb instances (scaling enabled), so more Reverb instances can be added later.

**RabbitMQ + Laravel Queue** - carries the `ClassifyMessageJob` (3 attempts with backoff). Once the attempts are exhausted, the Job is routed to the DLQ.

**Queue Worker** - consumes the Job, calls the classifier, stores the result and creates the ticket. It can be scaled with `docker compose up --scale worker=N`.

**Ollama** - runs the `llama3.2:3b` model in its own container and returns the classification as structured JSON (JSON Schema).

**PostgreSQL** - transactional data and history, including every classification for auditing.

**Prometheus, Loki and Grafana** - Prometheus scrapes metrics from RabbitMQ, PostgreSQL, Redis and the API and evaluates the alert rules; Grafana Alloy ships the container logs to Loki; Grafana draws the dashboards and queries both. Optional, enabled by a Compose profile.

## Modules

```
app/Modules/
  Chat/                    conversations, messages, enums and events
  Departments/             departments, including the triage department
  Operators/               operators and operator roles
  Tickets/                 ticket creation, routing and status (TicketService)
  Users/                   users and roles (customer, operator, admin)
  ArtificialIntelligence/  classifier, categories and ClassifyMessageJob
```

Controllers live in `App\Http\Controllers`, using Resources (`ConversationResource`, `MessageResource`) and Form Requests.

## Main flows

### Sending a message and classification

```mermaid
sequenceDiagram
    participant F as Angular
    participant A as Laravel API
    participant DB as PostgreSQL
    participant R as RabbitMQ
    participant W as Queue Worker
    participant O as Ollama
    participant RV as Reverb

    F->>A: POST /api/conversations/{id}/messages
    A->>DB: validates and saves the message
    A-->>RV: dispatches MessageSent
    RV-->>F: message in real time
    A-->>R: publishes ClassifyMessageJob
    A->>F: 201 (without waiting for the AI)
    R-->>W: delivers the Job
    W->>O: requests classification
    O->>W: category and confidence
    W->>DB: saves ai_classifications and creates the ticket
    W-->>RV: dispatches TicketCreated
    RV-->>F: ticket appears in the department panel
```

A new conversation follows the same flow: the first message is saved in the same transaction as the conversation.

### Classification and routing

1. The worker sends the text to Ollama and receives a category and a confidence score.
2. The result is stored in `ai_classifications`.
3. If the confidence is greater than or equal to the configured minimum (`CLASSIFICATION_MIN_CONFIDENCE`), the ticket is created in the category's department.
4. Otherwise, the ticket goes to the **triage** department for manual decision.
5. Conversations whose ticket was already routed are not reclassified, and a message is never classified twice (idempotency).

Verified end to end through the chat with the queue running: a message like "my computer won't turn on" becomes a successful classification (`TECHNICAL_SUPPORT`) and an open ticket in the Technical Support department.

### Failures

- **Ollama unavailable:** the Job is retried 3 times with backoff. When the attempts are exhausted, the failure is recorded in `ai_classifications` (`failed`) and the conversation is sent to triage, so it never stays without a ticket. The Job is routed through the `smartcenter.failed` exchange to the `default.dlq` queue.
- **Invalid model output:** retrying does not help, so the failure is recorded and the conversation goes straight to triage.
- **Broadcast failure:** a Reverb error does not break message sending.

The user's message is always persisted before any of this happens, so nothing is lost.

### Human service

1. The operator sees the tickets of their department in a panel, updated in real time.
2. The operator takes a ticket. Concurrent takeovers are protected: the second operator gets `409 Conflict`.
3. The operator replies through the chat and updates the ticket status (resolve, close).

## Classification contract

Input:

```json
{ "message": "I want to cancel my purchase and get my money back." }
```

Expected output:

```json
{
  "category": "REFUND",
  "confidence": 0.97
}
```

Categories: `COMPLAINT`, `REFUND`, `BILLING`, `SERVICE`, `TECHNICAL_SUPPORT`.

The backend validates the content and maps the category to a department. The model never accesses the database or runs SQL. The integration sits behind the `MessageClassifierInterface`, with the `OllamaClassifier` implementation registered in the `AppServiceProvider`.

## API

| Method | Route | Description |
|---|---|---|
| POST | `/api/users` | Registration (public) |
| POST | `/api/login` | Login, returns a Bearer token |
| POST | `/api/logout` | Logout |
| GET/POST | `/api/conversations` | List and create conversations (with the first message) |
| GET/POST | `/api/conversations/{id}/messages` | List and send messages |
| * | `/api/operator/tickets` | Operator routes: list department tickets, take, update status |
| GET | `/metrics` | Application metrics in Prometheus format (public, see [Observability](#observability)) |

Routes under `/api` are protected with `auth:sanctum`, except registration and login. Operator routes are restricted to operators.

## Data model

`users`, `operators`, `departments`, `conversations`, `messages`, `categories`, `tickets`, `ticket_assignments`, `ai_classifications`

User roles: customer, operator and admin. Messages store the sender type, and conversations and tickets use status enums.

## Observability

Optional Compose profile (`observability`) with Prometheus, Loki, Grafana Alloy, Grafana and exporters for PostgreSQL and Redis. RabbitMQ metrics come from its built-in `rabbitmq_prometheus` plugin.

```mermaid
flowchart LR
    Rabbit["RabbitMQ<br/><small>:15692 plugin</small>"]
    PgExp["postgres-exporter"]
    RedisExp["redis-exporter"]
    Api["Laravel API<br/><small>GET /metrics</small>"]
    Prom["Prometheus<br/><small>scrape every 15s</small>"]
    Graf["Grafana<br/><small>dashboards</small>"]

    Rabbit --> Prom
    PgExp --> Prom
    RedisExp --> Prom
    Api --> Prom
    Prom --> Graf
    Logs["Container logs<br/><small>stdout and stderr</small>"]
    Alloy["Grafana Alloy"]
    Loki["Loki<br/><small>7 days</small>"]

    Logs --> Alloy
    Alloy --> Loki
    Loki --> Graf
```

Each service exposes its numbers as plain text. Prometheus visits every target every 15 seconds and stores the values as time series, and Grafana queries Prometheus (PromQL) to draw the panels. Logs follow a second path: the containers write to stdout/stderr, Alloy reads them through the Docker socket, labels them by Compose service and sends them to Loki, which Grafana queries with LogQL.

### Application metrics

`MetricsController` serves `GET /metrics` with plain database queries, without extra packages:

| Metric | Type | Description |
|---|---|---|
| `smartcenter_tickets{status}` | gauge | Tickets by status, including `pending_triage` |
| `smartcenter_ai_classifications_total{status}` | counter | AI classifications by result |
| `smartcenter_ai_classification_avg_duration_seconds` | gauge | Average duration of successful classifications in the last hour (omitted when there are none) |

Ollama exposes no metrics of its own, so its latency and failures are read from `ai_classifications`.

### Dashboards

The **SmartCenter Overview** dashboard is provisioned from `observability/grafana/dashboards/smartcenter-overview.json`, so it is versioned and appears by itself in the *SmartCenter* folder. It shows the dead-letter queue, the triage backlog, the default queue backlog, the number of workers, tickets by status, classifications by result, the average classification duration, messages per queue and an error log panel.

Community dashboards can be imported from grafana.com (*Dashboards > New > Import*), for example RabbitMQ-Overview (ID 10991) and the ones for PostgreSQL and Redis exporters.

### Alerts

Rules live in `observability/prometheus/alerts.yml` and are visible at http://localhost:9090/alerts.

| Alert | Fires when |
|---|---|
| `TargetDown` | a metrics target stops answering for 1 minute |
| `DeadLetterQueueHasMessages` | `default.dlq` holds messages |
| `DefaultQueueBacklog` | more than 50 messages wait in `default` for 5 minutes |
| `NoQueueConsumers` | no worker consumes `default` for 2 minutes |
| `TriageBacklog` | more than 10 tickets sit in `pending_triage` for 10 minutes |
| `ClassificationsFailing` | any AI classification failed in the last 10 minutes |

Per-queue RabbitMQ metrics come from a second scrape job (`/metrics/detailed`), because the default endpoint only exposes aggregated numbers. There is no notification channel yet: alerts change state in Prometheus, but nobody is paged.

### Logs

Laravel logs to `stderr` (`LOG_CHANNEL=stderr` in the Compose file) so Docker captures them. In Grafana, open *Explore*, choose **Loki** and query by service:

```
{service="worker"}
{service=~"api|worker|reverb"} |~ "(?i)error|exception"
```

Logs are kept for 7 days.

The `/metrics` endpoint is unauthenticated. Protect it by network or token before exposing the API publicly, and change the default Grafana password.

## Continuous integration

Every push and pull request runs `.github/workflows/ci.yml`:

| Job | What it does |
|---|---|
| backend | Pint style check (`pint --test`) and the Laravel test suite against PostgreSQL |
| frontend | `npm ci` and a production build of the Angular app |
| docker | Builds the API image (no push), after backend and frontend pass |

The pipeline only validates. It does not publish images or deploy.

## Architecture decisions

- **Modular monolith:** a single Laravel core organized by modules, with auxiliary processes for real time, queues and AI.
- **Persist before acknowledging:** a message is only considered received after it is saved in PostgreSQL.
- **Asynchronous AI:** model slowness or downtime never blocks the chat.
- **AI as a classifier:** the model only returns structured data; the backend validates and decides the department.
- **Classifier interface:** allows swapping the provider or model without changing business rules.
- **Confidence-based triage:** classifications below the threshold are not routed automatically.
- **No conversation without a ticket:** when the AI fails for good, the conversation goes to triage.
- **Private channels:** users only receive events from their own conversations, and operators only from their departments.
- **Fault-tolerant broadcast:** a Reverb failure does not break message sending (try/catch in the controllers).
- **DLQ:** Jobs that exhaust their attempts are isolated for analysis and reprocessing.
- **RabbitMQ via adapter:** Laravel has no native driver; the project uses `vladimir-yuldashev/laravel-queue-rabbitmq`.
- **RabbitMQ without Horizon:** Laravel Horizon only works with Redis queues. RabbitMQ was kept because it provides the DLQ and fits the architecture, so queues are monitored through the RabbitMQ metrics plugin and Grafana instead.
- **Grafana stack instead of Datadog:** free, open source and runs in the same Compose file.
- **Metrics from the database:** the `/metrics` endpoint reads counts straight from PostgreSQL, so every number can be traced to a query.
- **Logs on stderr, shipped by Alloy:** Laravel writes logs to `stderr` instead of a file inside the container, so any collector can read them. Grafana Alloy was chosen over Promtail, which reached end of life in 2026.
- **Alerts as code:** rules and the main dashboard are plain files in the repository, so the observability setup is reproducible from a clone.
- **Everything in containers:** including Ollama, so cloning the repository is enough to run the project. A one-shot service creates the RabbitMQ queues and DLQ, and another downloads the model.

## Stack

PHP, Laravel, Sanctum, Angular, Laravel Echo, PostgreSQL, RabbitMQ, Laravel Queue, Laravel Reverb, Redis, Ollama (`llama3.2:3b`), Docker and Docker Compose, Prometheus, Loki, Grafana Alloy, Grafana, GitHub Actions.

## Scalability

Long-term goal: load balancing, horizontal scaling of API, Reverb and Workers, indexes and monitoring in PostgreSQL, observability of queues, and backups with restore testing.

The target of 1 million simultaneous connections is a goal to be validated with load testing, not a guaranteed capacity. Open connections and messages per second are different metrics and must be tested separately.

## Status

| Phase | Status |
|---|---|
| 1. Foundation (migrations, models, authentication) | Done |
| 2. Chat (conversations, messages, history) | Done |
| 3. Real time (Reverb, private channels) | Done |
| 4. Messaging (RabbitMQ, retries, DLQ) | Done |
| 5. Local AI (Ollama, confidence, triage) | Done (low-confidence test pending) |
| 6. Operators (department panels, take ticket, replies, status) | Done (forwarding from triage pending) |
| 7. Scalability (containers, CI, monitoring, load tests) | In progress: containers, CI, metrics, dashboards, alerts and logs done; delivery and load tests planned |

## MVP acceptance criteria

- [x] Registration and authentication
- [x] Users can start a conversation
- [x] Messages sent and received in real time
- [x] Messages persisted in PostgreSQL
- [x] Classification with local AI
- [x] Tickets routed to departments
- [x] Operators view and take authorized tickets
- [x] Operators reply through the chat
- [x] Conversation history preserved
- [x] Classification failures never lose messages (verified with Ollama stopped)

## Getting started

### With Docker (recommended)

Prerequisites: Docker with Compose. About 6 GB of memory available to Docker is recommended for the model.

```bash
git clone https://github.com/JoaoVitorResende/SmartCenter.git
cd SmartCenter

cp .env.example .env
```

In the `.env`, set `APP_KEY` (`php artisan key:generate --show` prints one) and the `REVERB_APP_*` values. Copy the Reverb key (`reverbKey`) into the Angular `environments` files in `frontend/`.

Start everything:

```bash
docker compose --profile app up -d --build
```

This starts PostgreSQL, RabbitMQ, Redis, Ollama, the API, Reverb, the queue worker and the frontend. It also runs the migrations, creates the RabbitMQ queues (including the DLQ) and downloads the model on the first run, which takes a few minutes.

Seed departments, categories and the demo operator:

```bash
docker compose --profile app run --rm migrate php artisan db:seed --force
```

| Service | URL |
|---|---|
| Frontend | http://localhost:4200 |
| API | http://localhost:8000 |
| Reverb | ws://localhost:8080 |
| RabbitMQ management | http://localhost:15672 (guest / guest) |
| Ollama (host port) | http://localhost:11435 |

Create a customer:

```bash
curl -X POST http://localhost:8000/api/users \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"name":"Customer","email":"customer@smartcenter.test","password":"password123"}'
```

The seeder creates an operator for the Finance department: `operador.financeiro@smartcenter.test` / `password123`.

Log in as the customer in one window and as the operator in another, send a message such as "my invoice shows the wrong amount" and watch the ticket appear in the operator panel.

### Observability (optional)

```bash
docker compose --profile app --profile observability up -d
```

To enable both profiles by default, add `COMPOSE_PROFILES=app,observability` to the `.env`.

| Service | URL |
|---|---|
| Prometheus | http://localhost:9090 (targets at `/targets`) |
| Grafana | http://localhost:3000 (admin / admin) |
| RabbitMQ metrics | http://localhost:15692/metrics |
| Application metrics | http://localhost:8000/metrics |
| Loki | http://localhost:3100/ready |

All five targets (rabbitmq, rabbitmq_queues, postgres, redis, laravel) should be `UP` in Prometheus, and the six alert rules should be inactive at `/alerts`.

Useful commands:

```bash
docker compose --profile app logs -f worker api reverb
docker compose --profile app up -d --scale worker=3
docker compose --profile app --profile observability down        # stop, keep data
docker compose --profile app --profile observability down -v     # stop and delete volumes
```

GPU acceleration for Ollama is optional. See the commented block in `docker-compose.yml`.

### Running locally (without containerizing the app)

Prerequisites: PHP, Composer, Node.js and Docker.

```bash
composer install
cp .env.example .env
php artisan key:generate

docker compose up -d                          # PostgreSQL, RabbitMQ, Redis, Ollama
docker compose exec ollama ollama pull llama3.2:3b
```

In the `.env`, point `DB_HOST`, `RABBITMQ_HOST` and `REDIS_HOST` to `127.0.0.1`, set `OLLAMA_URL=http://localhost:11435` and `QUEUE_CONNECTION=rabbitmq`. Then:

```bash
php artisan migrate
php artisan db:seed
```

In separate terminals:

```bash
php artisan serve
php artisan reverb:start
php artisan queue:work rabbitmq

cd frontend
npm install
ng serve                                      # http://localhost:4200
```

Before pushing, run the same checks as the CI:

```bash
./vendor/bin/pint        # formats the code (use --test to only check)
php artisan test
```

## Configuration

| Variable | Description |
|---|---|
| `CLASSIFICATION_MIN_CONFIDENCE` | Minimum confidence to route automatically. Below it, the ticket goes to triage. |
| `OLLAMA_URL` | Ollama endpoint (`http://ollama:11434` inside Docker). |
| `OLLAMA_MODEL` | Model used for classification. |
| `OLLAMA_TIMEOUT` | Request timeout in seconds. The first call loads the model and is slower. |
| `COMPOSE_PROFILES` | Optional. Profiles started by default, for example `app,observability`. |

The `default` queue has `x-dead-letter-exchange` (`smartcenter.failed`) and `x-dead-letter-routing-key` (`default.failed`) so failed Jobs reach `default.dlq`. In Docker this is created automatically.

## Roadmap

- Alert notifications (Alertmanager with Discord or e-mail)
- Continuous delivery: publish images to GHCR and deploy
- Forward tickets from triage to a department
- Customer registration screen in the Angular app
- Test for the low-confidence path
- Progressive load tests

## References

- [Laravel](https://laravel.com/docs)
- [Laravel Reverb](https://laravel.com/docs/reverb)
- [laravel-queue-rabbitmq](https://github.com/vyuldashev/laravel-queue-rabbitmq)
- [RabbitMQ Prometheus plugin](https://www.rabbitmq.com/docs/prometheus)
- [Prometheus](https://prometheus.io/docs)
- [Grafana](https://grafana.com/docs)
- [Ollama](https://ollama.com)
- [Angular](https://angular.dev)