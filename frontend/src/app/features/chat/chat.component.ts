import { Component, inject } from '@angular/core';
import { Router } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';

@Component({
  selector: 'app-chat',
  template: `
    <h1>Chat</h1>
    <p>Olá, {{ auth.user()?.name ?? 'usuário' }}</p>
    <button type="button" (click)="logout()">Sair</button>
  `,
})
export class ChatComponent {
  protected readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  logout(): void {
    this.auth.logout();
    this.router.navigate(['/login']);
  }
}