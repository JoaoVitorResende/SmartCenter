# SmartCenter

![Laravel](https://img.shields.io/badge/Laravel-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)
![Angular](https://img.shields.io/badge/Angular-DD0031?style=for-the-badge&logo=angular&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-4169E1?style=for-the-badge&logo=postgresql&logoColor=white)
![RabbitMQ](https://img.shields.io/badge/RabbitMQ-FF6600?style=for-the-badge&logo=rabbitmq&logoColor=white)

Customer service platform built with **PHP / Laravel** as a **modular monolith**, with asynchronous processing via **RabbitMQ**, real time with **Laravel Reverb**, and request classification by a local AI (**Ollama**).

The AI only classifies and routes. It does not answer users or resolve requests: after routing, the service is handled by human operators.

## Repository structure

| Folder | Content |
|---|---|
| `/` | Laravel API, workers, Reverb and business modules |
| `frontend/` | Angular: login, user chat and operator panels (in development) |

## Architecture

```mermaid
flowchart LR
    Angular["Angular<br/><small>chat and panels</small>"]

    subgraph Laravel["Laravel (modular monolith)"]
        Api["Laravel API<br/><small>Sanctum, rules, persistence</small>"]
        Reverb["Laravel Reverb<br/><small>real-time events</small>"]
        Worker["Queue Worker<br/><small>ClassifyMessageJob</small>"]
    end

    Pg[("PostgreSQL<br/><small>messages, tickets, history</small>")]

    subgraph Async["Messaging"]
        Rabbit["RabbitMQ<br/><small>default queue + DLQ</small>"]
    end

    Ollama["Ollama<br/><small>llama3.2:3b</small>"]

    Angular --> Api
    Angular <-. WebSocket .-> Reverb

    Api --> Pg
    Api -.-> Rabbit
    Api -.-> Reverb
    Rabbit -.-> Worker
    Worker --> Ollama
    Worker --> Pg
```

**Legend:** solid arrows = synchronous calls; dashed = asynchronous (Jobs and events) or WebSocket.

## Components

**Angular** - front-end. Authenticates with a Bearer token (Sanctum), consumes the API and listens to the conversation's private channel via Laravel Echo.

**Laravel API** - authentication, validation, business rules and persistence. Saves the message, dispatches the Job and the event, and acknowledges receipt without waiting for the AI.

**Laravel Reverb** - delivers the `MessageSent` event over WebSocket on the private channel `conversations.{id}`, authorized per user.

**RabbitMQ + Laravel Queue** - carries the `ClassifyMessageJob` (3 attempts with backoff). Once the attempts are exhausted, the Job is routed to the DLQ.

**Queue Worker** - consumes the Job, calls the classifier, stores the result and creates the ticket.

**Ollama** - runs the `llama3.2:3b` model locally and returns the classification as structured JSON (JSON Schema).

**PostgreSQL** - transactional data and history, including every classification for auditing.

## Modules

```
app/Modules/
  Chat/                    conversations, messages, enums and events
  Tickets/                 ticket creation and routing (TicketService)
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
```

A new conversation follows the same flow: the first message is saved in the same transaction as the conversation.

### Classification and routing

1. The worker sends the text to Ollama and receives a category and a confidence score.
2. The result is stored in `ai_classifications`.
3. If the confidence is greater than or equal to `smartcenter.classification.min_confidence` (0.7), the ticket is created in the category's department.
4. Otherwise, the ticket goes to the **triage** department for manual decision.

Verified end to end through the chat with the queue running: a message like "my computer won't turn on" becomes a successful classification (`TECHNICAL_SUPPORT`) and an open ticket in the Technical Support department.

### Failures

If the Job fails 3 times, it is routed through the `smartcenter.failed` exchange to the `default.dlq` queue. The user's message is already persisted, so nothing is lost.

### Human service (in development)

1. The operator sees the tickets of their department in a panel.
2. The operator takes a ticket, which must be protected against concurrent takeovers.
3. The operator replies through the chat and updates the ticket status.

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

Routes protected with `auth:sanctum`.

## Data model

`users`, `operators`, `departments`, `conversations`, `messages`, `categories`, `tickets`, `ticket_assignments`, `ai_classifications`

User roles: customer, operator and admin. Messages store the sender type, and conversations and tickets use status enums.

## Architecture decisions

- **Modular monolith:** a single Laravel core organized by modules, with auxiliary processes for real time, queues and AI.
- **Persist before acknowledging:** a message is only considered received after it is saved in PostgreSQL.
- **Asynchronous AI:** model slowness or downtime never blocks the chat.
- **AI as a classifier:** the model only returns structured data; the backend validates and decides the department.
- **Classifier interface:** allows swapping the provider or model without changing business rules.
- **Confidence-based triage:** classifications below the threshold are not routed automatically.
- **Private channels:** users only receive events from their own conversations.
- **Fault-tolerant broadcast:** a Reverb failure does not break message sending (try/catch in the controllers).
- **DLQ:** Jobs that exhaust their attempts are isolated for analysis and reprocessing.
- **RabbitMQ via adapter:** Laravel has no native driver; the project uses `vladimir-yuldashev/laravel-queue-rabbitmq`.

> Redis and full containerization of the application are still proposals, not implemented decisions. Today Docker is used only for RabbitMQ.

## Stack

PHP, Laravel, Sanctum, Angular, Laravel Echo, PostgreSQL, RabbitMQ, Laravel Queue, Laravel Reverb, Ollama (`llama3.2:3b`) and Docker (RabbitMQ).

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
| 5. Local AI (Ollama, confidence, triage) | Working end to end (low-confidence and Ollama-down tests pending) |
| 6. Operators (department panels, take ticket, replies, status) | In development |
| 7. Scalability (containers, monitoring, load tests) | Planned |

## MVP acceptance criteria

- [x] Registration and authentication
- [x] Users can start a conversation
- [x] Messages sent and received in real time
- [x] Messages persisted in PostgreSQL
- [x] Classification with local AI
- [x] Tickets routed to departments
- [x] Conversation history preserved
- [ ] Operators view and take authorized tickets
- [ ] Operators reply through the chat
- [ ] Classification failures never lose messages (pending test with Ollama down)

## Getting started

Prerequisites: PHP, Composer, PostgreSQL, Docker, Ollama and Node.js.

```bash
git clone https://github.com/JoaoVitorResende/SmartCenter.git
cd SmartCenter

composer install
cp .env.example .env
php artisan key:generate
```

In the `.env`, configure the database, `QUEUE_CONNECTION=rabbitmq` and the `RABBITMQ_*` variables. Then:

```bash
docker compose up -d                 # RabbitMQ
ollama pull llama3.2:3b

php artisan migrate
php artisan db:seed
php artisan rabbitmq:queue-declare default
php artisan reverb:install           # generates REVERB_APP_KEY
```

Copy the Reverb key (`reverbKey`) into the Angular `environments` files.

In separate terminals:

```bash
php artisan serve
php artisan reverb:start
php artisan queue:work rabbitmq

cd frontend
npm install
ng serve                             # http://localhost:4200
```

The `default` queue must have `x-dead-letter-exchange` (`smartcenter.failed`) and `x-dead-letter-routing-key` (`default.failed`) for the DLQ to work.

## References

- [Laravel](https://laravel.com/docs)
- [Laravel Reverb](https://laravel.com/docs/reverb)
- [laravel-queue-rabbitmq](https://github.com/vyuldashev/laravel-queue-rabbitmq)
- [Ollama](https://ollama.com)
- [Angular](https://angular.dev)
