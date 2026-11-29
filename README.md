# SmartCenter

Customer support platform where an AI classifies incoming requests and routes them to the right department. Human operators handle the conversation after routing. The AI only classifies and routes; it never answers the customer.

This repository is the Laravel backend. It started as a simple user registration API and is being evolved into the SmartCenter architecture.

## Status

- [x] User registration and CRUD
- [x] Authentication with Laravel Sanctum (token based)
- [x] Phase 1 database schema (migrations, models, enums, seeders)
- [ ] Chat (conversations and messages)
- [ ] Real time with Laravel Reverb
- [ ] Queue processing with RabbitMQ
- [ ] Local AI classification with Ollama
- [ ] Operator panels and ticket assignment
- [ ] Scalability and load tests

## Stack

- PHP 8.2+ and Laravel
- Laravel Sanctum for API authentication
- SQLite for local development (PostgreSQL is the target database)
- Planned: RabbitMQ with Laravel Queue, Laravel Reverb, Redis, Ollama, Angular frontend

## Getting started

Requirements: PHP 8.2+ and Composer.

```bash
git clone https://github.com/JoaoVitorResende/SmartCenter.git
cd SmartCenter
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

On Windows PowerShell, use `copy .env.example .env` instead of `cp`.

The API runs at `http://127.0.0.1:8000`.

## Authentication

Protected routes require a Sanctum token in the `Authorization` header:

```
Authorization: Bearer <token>
```

Get a token with `POST /api/login`.

## Endpoints

| Method | Route | Auth | Description |
| --- | --- | --- | --- |
| GET | /api/ping | No | Health check |
| POST | /api/users | No | Register a user |
| POST | /api/login | No | Log in and receive a token |
| POST | /api/logout | Yes | Revoke the current token |
| GET | /api/users | Yes | List users |
| GET | /api/users/{id} | Yes | Get a user by id |
| PUT | /api/users/{id} | Yes | Update a user |
| DELETE | /api/users/{id} | Yes | Delete a user |

Example:

```bash
curl -X POST http://127.0.0.1:8000/api/users \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"name":"Jane Doe","email":"jane@example.com","password":"a-strong-password"}'
```

The `role` field is ignored on registration. New users are always created as `customer`.

## Data model

| Table | Purpose |
| --- | --- |
| users | Users, with a role (customer, operator, admin) |
| operators | Operators linked to a user and a department |
| departments | Departments, including a triage department |
| categories | Request categories, each mapped to a department |
| conversations | Customer conversations |
| messages | Messages, with sender type (customer, operator, system) |
| tickets | Support requests, one per conversation |
| ticket_assignments | History of operator assignments |
| ai_classifications | History of AI classifications for auditing |

The AI returns only a category. The backend maps the category to a department. Low confidence results go to the triage department for manual handling.

## Project structure

```
app/
  Models/User.php
  Modules/
    ArtificialIntelligence/
    Chat/
    Departments/
    Operators/
    Tickets/
    Users/
database/
  migrations/
  seeders/
tests/
  Feature/
```

Each module groups its own models and enums. Controllers, services, jobs and events will be added to the modules as the phases advance.

## Tests

```bash
php artisan test
```

## Roadmap

The implementation follows seven phases: foundation, chat, real time, messaging, local AI, operators and scalability. Phase 1 is done.