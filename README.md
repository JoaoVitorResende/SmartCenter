# SmartCenter

Customer support platform where authenticated users chat with support, and a locally hosted AI classifies each request and routes it to the right department. Human operators handle the conversation after routing.

The AI only classifies and routes. It never replies to the user or resolves requests.

## Status

Work in progress. Implemented so far:

- User registration and token-based authentication (Laravel Sanctum)
- Angular frontend with login, auth guard and HTTP interceptor

Planned (see the architecture document, phases 2 to 7):

- Chat (conversations and messages)
- Real-time updates with Laravel Reverb
- Asynchronous processing with RabbitMQ and Laravel Queue
- Local message classification with Ollama
- Operator panels, ticket assignment and status
- Containerization and load testing

## Tech stack

| Layer | Technology |
| --- | --- |
| Backend | PHP / Laravel |
| Frontend | Angular |
| Database | PostgreSQL |
| Messaging | RabbitMQ + Laravel Queue |
| Real time | Laravel Reverb |
| Local AI | Ollama |

Architecture: modular monolith.

## Repository structure

```
SmartCenter/
  app/ routes/ database/ ...   Laravel backend
  frontend/                    Angular frontend
```

## Running locally

Requirements: PHP, Composer, Node.js and the Angular CLI (`npm install -g @angular/cli`). The database configured in `.env` must be running before the migrations.

### First-time setup

Backend:

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
```

Frontend:

```bash
cd frontend
npm install
```

### Start the project

Use two terminal tabs.

Backend (API at `http://localhost:8000/api`):

```bash
php artisan serve
```

Frontend (app at `http://localhost:4200`):

```bash
cd frontend
ng serve
```

Press `Ctrl + C` in each tab to stop.

## API

| Method | Route | Auth | Description |
| --- | --- | --- | --- |
| GET | `/api/ping` | No | Health check |
| POST | `/api/users` | No | Create a user |
| POST | `/api/login` | No | Returns `{ token, user }` |
| POST | `/api/logout` | Bearer token | Revokes the current token |
| GET | `/api/users` | Bearer token | List users |
| GET | `/api/users/{id}` | Bearer token | Show a user |
| PUT | `/api/users/{id}` | Bearer token | Update a user |
| DELETE | `/api/users/{id}` | Bearer token | Delete a user |