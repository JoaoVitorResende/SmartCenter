import { Injectable, inject } from '@angular/core';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { environment } from '../../../environments/environment';
import { AuthService } from '../auth/auth.service';
import { Message } from '../../features/chat/chat.service';

// Ajuste o caminho do import de Message se o seu chat.service estiver em outra pasta.

declare global {
  interface Window {
    Pusher: typeof Pusher;
  }
}

@Injectable({ providedIn: 'root' })
export class RealtimeService {
  private readonly authService = inject(AuthService);

  private echo: Echo<'reverb'> | null = null;
  private currentChannel: string | null = null;

  subscribe(conversationId: number, onMessage: (message: Message) => void): void {
    this.leave();

    const echo = this.getEcho();

    if (echo === null) {
      return;
    }

    const channelName = `conversations.${conversationId}`;

    // O ponto antes do nome indica que o evento usa broadcastAs() personalizado.
    echo.private(channelName).listen('.MessageSent', (message: Message) => {
      onMessage(message);
    });

    this.currentChannel = channelName;
  }

  leave(): void {
    if (this.echo !== null && this.currentChannel !== null) {
      this.echo.leave(this.currentChannel);
    }

    this.currentChannel = null;
  }

  // Chamar no logout: a conexão guarda o token antigo.
  disconnect(): void {
    this.leave();

    if (this.echo !== null) {
      this.echo.disconnect();
      this.echo = null;
    }
  }

  private getEcho(): Echo<'reverb'> | null {
    if (this.echo !== null) {
      return this.echo;
    }

    const token = this.authService.getToken();

    if (token === null || token === '') {
      return null;
    }

    window.Pusher = Pusher;

    this.echo = new Echo({
      broadcaster: 'reverb',
      key: environment.reverbKey,
      wsHost: environment.reverbHost,
      wsPort: environment.reverbPort,
      wssPort: environment.reverbPort,
      forceTLS: false,
      enabledTransports: ['ws', 'wss'],
      authEndpoint: `${environment.apiUrl}/broadcasting/auth`,
      auth: {
        headers: {
          Authorization: `Bearer ${token}`,
          Accept: 'application/json',
        },
      },
    });

    return this.echo;
  }
}