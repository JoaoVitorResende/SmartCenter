import { DatePipe } from '@angular/common';
import { Component, OnDestroy, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';
import { RealtimeService } from '../../core/realtime/realtime.service';
import { ChatService, Conversation, Message } from './chat.service';

@Component({
  selector: 'app-chat',
  standalone: true,
  imports: [FormsModule, DatePipe],
  template: `
    <div class="chat">
      <aside class="sidebar">
        <button class="new" type="button" (click)="newConversation()">Nova conversa</button>

        <div class="list">
          @for (conversation of conversations(); track conversation.id) {
            <button
              type="button"
              class="item"
              [class.active]="conversation.id === selectedId()"
              (click)="selectConversation(conversation.id)"
            >
              Conversa #{{ conversation.id }}
              <small>{{ conversation.status }}</small>
            </button>
          }
        </div>

        <div class="footer">
          @if (authService.user(); as currentUser) {
            <span class="user">{{ currentUser.name }}</span>
          }
          <button class="logout" type="button" (click)="logout()">Sair</button>
        </div>
      </aside>

      <section class="main">
        <div class="messages">
          @if (messages().length === 0) {
            <p class="empty">Envie uma mensagem para iniciar o atendimento.</p>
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

        <div class="composer">
          <textarea
            rows="2"
            placeholder="Digite sua mensagem"
            [(ngModel)]="draft"
            (keydown.enter)="onEnter($event)"
          ></textarea>
          <button type="button" [disabled]="sending()" (click)="send()">Enviar</button>
        </div>
      </section>
    </div>
  `,
  styles: [
    `
      .chat { display: flex; height: 100vh; font-family: sans-serif; }
      .sidebar { width: 260px; border-right: 1px solid #ddd; padding: 12px; display: flex; flex-direction: column; }
      .sidebar .list { flex: 1; overflow-y: auto; margin-top: 6px; }
      .sidebar button { width: 100%; text-align: left; padding: 10px; margin-bottom: 6px; cursor: pointer; }
      .sidebar .new { background: #1a73e8; color: #fff; border: 0; border-radius: 6px; }
      .sidebar .item { background: #fff; border: 1px solid #ddd; border-radius: 6px; }
      .sidebar .item.active { border-color: #1a73e8; background: #e8f0fe; }
      .sidebar small { display: block; color: #777; }
      .sidebar .footer { border-top: 1px solid #ddd; padding-top: 10px; }
      .sidebar .user { display: block; margin-bottom: 8px; color: #555; font-size: 14px; }
      .sidebar .logout { background: #fff; border: 1px solid #c62828; color: #c62828; border-radius: 6px; text-align: center; margin-bottom: 0; }
      .main { flex: 1; display: flex; flex-direction: column; }
      .messages { flex: 1; padding: 16px; overflow-y: auto; display: flex; flex-direction: column; gap: 8px; }
      .empty { color: #888; text-align: center; margin-top: 40px; }
      .bubble { max-width: 70%; padding: 8px 12px; border-radius: 10px; background: #f1f3f4; align-self: flex-start; }
      .bubble.mine { background: #1a73e8; color: #fff; align-self: flex-end; }
      .bubble p { margin: 0; white-space: pre-wrap; }
      .bubble small { opacity: 0.7; font-size: 11px; }
      .error { color: #c62828; padding: 0 16px; }
      .composer { display: flex; gap: 8px; padding: 12px; border-top: 1px solid #ddd; }
      .composer textarea { flex: 1; resize: none; padding: 8px; }
      .composer button { padding: 0 20px; cursor: pointer; }
    `,
  ],
})
export class ChatComponent implements OnInit, OnDestroy {
  private readonly chatService = inject(ChatService);
  private readonly realtimeService = inject(RealtimeService);
  private readonly router = inject(Router);
  readonly authService = inject(AuthService);

  readonly conversations = signal<Conversation[]>([]);
  readonly messages = signal<Message[]>([]);
  readonly selectedId = signal<number | null>(null);
  readonly sending = signal(false);
  readonly error = signal<string | null>(null);

  draft = '';

  ngOnInit(): void {
    this.loadConversations();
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

  logout(): void {
    this.realtimeService.disconnect();
    this.authService.logout();
    this.router.navigate(['/login']);
  }

  newConversation(): void {
    this.realtimeService.leave();
    this.selectedId.set(null);
    this.messages.set([]);
    this.error.set(null);
  }

  selectConversation(id: number): void {
    this.selectedId.set(id);
    this.error.set(null);

    this.chatService.getMessages(id).subscribe({
      next: (list) => {
        this.messages.set(list);
        // Passa a escutar a conversa só depois do histórico carregado.
        this.realtimeService.subscribe(id, (message) => this.appendMessage(message));
      },
      error: () => this.error.set('Não foi possível carregar as mensagens.'),
    });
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

    if (content === '' || this.sending()) {
      return;
    }

    this.sending.set(true);
    this.error.set(null);

    const conversationId = this.selectedId();

    if (conversationId === null) {
      this.chatService.createConversation(content).subscribe({
        next: (conversation) => {
          this.conversations.update((list) => [conversation, ...list]);
          this.draft = '';
          this.sending.set(false);
          // A resposta traz só a conversa; as mensagens são buscadas em seguida.
          this.selectConversation(conversation.id);
        },
        error: () => {
          this.error.set('Não foi possível iniciar a conversa.');
          this.sending.set(false);
        },
      });
      return;
    }

    this.chatService.sendMessage(conversationId, content).subscribe({
      next: (message) => {
        this.appendMessage(message);
        this.draft = '';
        this.sending.set(false);
      },
      error: () => {
        this.error.set('Não foi possível enviar a mensagem.');
        this.sending.set(false);
      },
    });
  }

  // A mesma mensagem pode chegar pela resposta HTTP e pelo WebSocket:
  // só entra na lista se o id ainda não estiver nela.
  private appendMessage(message: Message): void {
    this.messages.update((list) => {
      const alreadyExists = list.some((item) => item.id === message.id);

      if (alreadyExists) {
        return list;
      }

      return [...list, message];
    });
  }

  private loadConversations(): void {
    this.chatService.getConversations().subscribe({
      next: (list) => this.conversations.set(list),
      error: () => this.error.set('Não foi possível carregar as conversas.'),
    });
  }
}