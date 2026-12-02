# SmartCenter

![Laravel](https://img.shields.io/badge/Laravel-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)
![Angular](https://img.shields.io/badge/Angular-DD0031?style=for-the-badge&logo=angular&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-4169E1?style=for-the-badge&logo=postgresql&logoColor=white)
![RabbitMQ](https://img.shields.io/badge/RabbitMQ-FF6600?style=for-the-badge&logo=rabbitmq&logoColor=white)

Plataforma de atendimento ao cliente construída em **PHP / Laravel** como **monólito modular**, com processamento assíncrono via **RabbitMQ**, tempo real com **Laravel Reverb** e classificação de solicitações por uma IA local (**Ollama**).

A IA somente classifica e direciona. Ela não responde ao usuário nem resolve solicitações: o atendimento após o direcionamento é feito por operadores humanos.

## Repositórios

| Serviço | Repositório | Responsabilidade |
|---|---|---|
| SmartCenter | [SmartCenter](https://github.com/JoaoVitorResende/SmartCenter) | API Laravel, workers, Reverb e módulos de negócio |
| SmartCenter Web | A definir | Chat do usuário e painéis dos operadores (Angular) |

## Arquitetura

```mermaid
flowchart LR
    Angular["Angular<br/><small>chat e painéis</small>"]
    LB["Load Balancer<br/><small>HTTP + WebSocket</small>"]

    subgraph Laravel["Laravel (monólito modular)"]
        Api["Laravel API<br/><small>auth, regras, persistência</small>"]
        Reverb["Laravel Reverb<br/><small>eventos em tempo real</small>"]
        Worker["Queue Workers<br/><small>consomem Jobs</small>"]
    end

    subgraph Data["Dados"]
        Pg[("PostgreSQL<br/><small>mensagens, tickets, histórico</small>")]
        Redis[("Redis<br/><small>proposto</small>")]
    end

    subgraph Async["Mensageria"]
        Rabbit["RabbitMQ<br/><small>fila + DLQ</small>"]
    end

    subgraph AI["IA local"]
        Ollama["Ollama<br/><small>classificação</small>"]
    end

    Angular --> LB
    LB --> Api
    LB <-.-> Reverb

    Api --> Pg
    Api -.-> Rabbit
    Rabbit -.-> Worker
    Worker --> Ollama
    Worker --> Pg
    Worker -.-> Reverb
    Reverb -.-> Redis
```

**Legenda:** setas sólidas = chamadas síncronas; tracejadas = assíncrono (Jobs e eventos) ou WebSocket.

## Componentes

**Angular** - front-end. Consome a API e recebe eventos em tempo real. Oferece o chat do usuário e os painéis dos operadores por departamento.

**Load Balancer / Reverse Proxy** - distribui requisições HTTP e conexões WebSocket entre as instâncias.

**Laravel API** - autenticação, autorização, validação, regras de negócio e persistência. Confirma o recebimento da mensagem sem esperar a IA.

**Laravel Reverb** - entrega eventos (`MessageSent`, `TicketCreated`, `TicketAssigned`, `TicketUpdated`) por WebSocket em canais privados e autorizados.

**RabbitMQ + Laravel Queue** - transporta os Jobs de classificação. Falhas são reprocessadas e, ao exceder as tentativas, isoladas em uma DLQ.

**Queue Workers** - consomem os Jobs, chamam a IA, validam o resultado e criam ou atualizam o ticket.

**Ollama** - executa o modelo de linguagem em infraestrutura própria e retorna uma classificação estruturada.

**PostgreSQL** - dados transacionais e histórico do atendimento, incluindo o histórico de classificações para auditoria.

## Módulos

```
app/Modules/
  Authentication/        login, logout, autenticação e autorização
  Users/                 cadastro e gestão de usuários
  Operators/             cadastro, permissões e gestão de operadores
  Departments/           cadastro e gestão de departamentos
  Chat/                  conversas, mensagens, eventos e histórico
  Tickets/               criação, direcionamento, atribuição e status
  ArtificialIntelligence/ contratos, integração com Ollama, DTOs e classificação
```

## Fluxos principais

### Envio de mensagem e classificação

```mermaid
sequenceDiagram
    participant F as Angular
    participant A as Laravel API
    participant DB as PostgreSQL
    participant R as RabbitMQ
    participant W as Queue Worker
    participant O as Ollama
    participant RV as Reverb

    F->>A: POST mensagem
    A->>DB: valida e grava a mensagem
    A-->>R: publica Job de classificação
    A->>F: confirma o recebimento
    R-->>W: entrega o Job
    W->>O: solicita classificação
    O->>W: categoria, departamento e confiança
    W->>DB: valida e cria/atualiza o ticket
    W-->>RV: publica TicketCreated
    RV-->>F: atualiza o painel do departamento
```

### Atendimento humano

1. O operador do departamento vê o ticket no painel, recebido em tempo real.
2. Ele assume o ticket. A atribuição é protegida contra concorrência, então dois operadores não assumem o mesmo ticket.
3. O operador responde pelo chat e o usuário recebe a mensagem via Reverb.

### Triagem manual

Se a confiança da classificação ficar abaixo do limite mínimo definido pela aplicação, o ticket não é direcionado automaticamente e segue para uma fila de triagem manual.

## Contrato de classificação

Entrada:

```json
{ "message": "Quero cancelar minha compra e receber meu dinheiro." }
```

Saída esperada:

```json
{
  "category": "REFUND",
  "department": "FINANCIAL",
  "confidence": 0.97
}
```

O backend valida o conteúdo e decide o que fazer. O modelo não acessa o banco nem executa SQL. A integração fica atrás da interface `MessageClassifierInterface`, com a implementação `OllamaClassifier`.

## Modelo de dados

`users`, `operators`, `departments`, `conversations`, `messages`, `categories`, `tickets`, `ticket_assignments`, `ai_classifications`

## Decisões de arquitetura

- **Monólito modular:** um único núcleo Laravel organizado por módulos, com processos auxiliares para tempo real, filas e IA.
- **Persistir antes de confirmar:** a mensagem só é considerada recebida depois de gravada no PostgreSQL.
- **IA assíncrona:** lentidão ou queda do modelo nunca bloqueia o chat nem causa perda de mensagens.
- **IA como classificadora:** o modelo só devolve dados estruturados; o backend valida e decide.
- **Interface para o classificador:** permite trocar provedor ou modelo sem alterar as regras de negócio.
- **Canais privados:** usuários só recebem eventos das próprias conversas e operadores só acessam atendimentos permitidos.
-
