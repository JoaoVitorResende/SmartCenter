import { DatePipe } from '@angular/common';
import { Component, OnDestroy, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router } from '@angular/router';
import { AuthService } from '../../../core/auth/auth.service';
import { RealtimeService } from '../../../core/realtime/realtime.service';
import { ChatService, Message } from '../../chat/chat.service';
import { OperatorService, STATUS_LABELS, Ticket } from '../operator.service';

@Component({
  selector: 'app-operator-attendance',
  standalone: true,
  imports: [FormsModule, DatePipe],
  template: `
    <div class="attendance">
      <header class="top">
        <button class="back" type="button" (click)="back()">Voltar</button>

        @if (ticket(); as current) {
          <div class="title">
            <strong>Ticket #{{ current.id }}</strong>
            <span class="badge">{{ statusLabel() }}</span>
          </div>

          <div class="actions">
            <button
              type="button"
              class="resolve"
              [disabled]="!canReply() || updating()"
              (click)="changeStatus('resolved')"
            >
              Resolver
            </button>
            <button
              type="button"
              class="close"
              [disabled]="!canReply() || updating()"
              (click)="changeStatus('closed')"
            >
              Fechar
            </button>
          </div>
        }
      </header>

      <div class="messages">
        @if (messages().length === 0 && ticket() !== null) {
          <p class="empty">Sem mensagens nesta conversa.</p>
        }

        @for (message of messages(); track message.id) {
          <div class="bubble" [class.mine]="isMine(message)">
            <p>{{ message.content }}</p>
            <small>{{ message.created_at | date: 'dd/MM/yyyy HH:mm' }}</small>
          </div>
        }
      </div>

      @if (error()) {
        <p class="error">{{ error() }}</p>
      }

      @if (canReply()) {
        <div class="composer">
          <textarea
            rows="2"
            placeholder="Responder ao cliente"
            [(ngModel)]="draft"
            (keydown.enter)="onEnter($event)"
          ></textarea>
          <button type="button" [disabled]="sending()" (click)="send()">Enviar</button>
        </div>
      } @else if (ticket() !== null) {
        <p class="closed">Este ticket não aceita mais respostas.</p>
      }
    </div>
  `,
  styles: [
    `
      .attendance { display: flex; flex-direction: column; height: 100vh; font-family: sans-serif; }
      .top { display: flex; align-items: center; gap: 16px; padding: 12px 16px; border-bottom: 1px solid #ddd; }
      .top .title { flex: 1; display: flex; align-items: center; gap: 8px; }
      .top button { padding: 8px 14px; cursor: pointer; border-radius: 6px; border: 1px solid #ddd; background: #fff; }
      .top .resolve { background: #1e7e34; color: #fff; border: 0; }
      .top .close { border-color: #c62828; color: #c62828; }
      .top button:disabled { opacity: 0.5; cursor: default; }
      .actions { display: flex; gap: 8px; }
      .badge { padding: 2px 8px; border-radius: 10px; font-size: 12px; background: #eee; }
      .messages { flex: 1; padding: 16px; overflow-y: auto; display: flex; flex-direction: column; gap: 8px; }
      .empty { color: #888; text-align: center; margin-top: 40px; }
      .bubble { max-width: 70%; padding: 8px 12px; border-radius: 10px; background: #f1f3f4; align-self: flex-start; }
      .bubble.mine { background: #1a73e8; color: #fff; align-self: flex-end; }
      .bubble p { margin: 0; white-space: pre-wrap; }
      .bubble small { opacity: 0.7; font-size: 11px; }
      .error { color: #c62828; padding: 0 16px; }
      .closed { color: #777; text-align: center; padding: 12px; border-top: 1px solid #ddd; margin: 0; }
      .composer { display: flex; gap: 8px; padding: 12px; border-top: 1px solid #ddd; }
      .composer textarea { flex: 1; resize: none; padding: 8px; }
      .composer button { padding: 0 20px; cursor: pointer; }
    `,
  ],
})
export class OperatorAttendanceComponent implements OnInit, OnDestroy {
  private readonly operatorService = inject(OperatorService);
  private readonly chatService = inject(ChatService);
  private readonly realtimeService = inject(RealtimeService);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly authService = inject(AuthService);

  readonly ticket = signal<Ticket | null>(null);
  readonly messages = signal<Message[]>([]);
  readonly error = signal<string | null>(null);
  readonly sending = signal(false);
  readonly updating = signal(false);

  draft = '';

  // Só responde quem assumiu o ticket e enquanto ele estiver em atendimento.
  readonly canReply = computed(() => {
    const current = this.ticket();
    const myOperatorId = this.authService.user()?.operator_id ?? null;

    return (
      current !== null &&
      current.status === 'assigned' &&
      myOperatorId !== null &&
      current.operator_id === myOperatorId
    );
  });

  readonly statusLabel = computed(() => {
    const current = this.ticket();

    return current === null ? '' : (STATUS_LABELS[current.status] ?? current.status);
  });

  ngOnInit(): void {
    const ticketId = Number(this.route.snapshot.paramMap.get('ticketId'));

    if (!Number.isInteger(ticketId) || ticketId <= 0) {
      this.error.set('Ticket inválido.');
      return;
    }

    this.operatorService.getTicket(ticketId).subscribe({
      next: (ticket) => {
        this.ticket.set(ticket);
        this.loadMessages(ticket.conversation_id);
      },
      error: () => this.error.set('Não foi possível carregar o ticket.'),
    });
  }

  ngOnDestroy(): void {
    this.realtimeService.leave();
  }

  isMine(message: Message): boolean {
    const currentUser = this.authService.user();

    if (currentUser === null) {
      return false;
    }

    return message.sender_id === currentUser.id;
  }

  back(): void {
    this.router.navigate(['/operator']);
  }

  onEnter(event: Event): void {
    const keyboardEvent = event as KeyboardEvent;

    // Shift+Enter quebra linha; Enter sozinho envia.
    if (keyboardEvent.shiftKey) {
      return;
    }

    keyboardEvent.preventDefault();
    this.send();
  }

  send(): void {
    const content = this.draft.trim();
    const current = this.ticket();

    if (content === '' || this.sending() || current === null || !this.canReply()) {
      return;
    }

    this.sending.set(true);
    this.error.set(null);

    this.chatService.sendMessage(current.conversation_id, content).subscribe({
      next: (message) => {
        this.appendMessage(message);
        this.draft = '';
        this.sending.set(false);
      },
      error: () => {
        this.error.set('Não foi possível enviar a resposta.');
        this.sending.set(false);
      },
    });
  }

  changeStatus(status: 'resolved' | 'closed'): void {
    const current = this.ticket();

    if (current === null || this.updating()) {
      return;
    }

    this.updating.set(true);
    this.error.set(null);

    this.operatorService.updateStatus(current.id, status).subscribe({
      next: (updated) => {
        this.ticket.set(updated);
        this.updating.set(false);
      },
      error: () => {
        this.error.set('Não foi possível atualizar o status.');
        this.updating.set(false);
      },
    });
  }

  private loadMessages(conversationId: number): void {
    this.chatService.getMessages(conversationId).subscribe({
      next: (list) => {
        this.messages.set(list);
        // Passa a escutar a conversa só depois do histórico carregado.
        this.realtimeService.subscribe(conversationId, (message) => this.appendMessage(message));
      },
      error: () => this.error.set('Não foi possível carregar as mensagens.'),
    });
  }

  // A mesma mensagem pode chegar pela resposta HTTP e pelo WebSocket.
  private appendMessage(message: Message): void {
    this.messages.update((list) => {
      const alreadyExists = list.some((item) => item.id === message.id);

      return alreadyExists ? list : [...list, message];
    });
  }
}