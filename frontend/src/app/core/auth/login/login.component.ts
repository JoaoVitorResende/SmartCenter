import { HttpErrorResponse } from '@angular/common/http';
import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router } from '@angular/router';
import { AuthService } from '../../../core/auth/auth.service';

@Component({
  selector: 'app-login',
  imports: [ReactiveFormsModule],
  template: `
    <main class="login">
      <form [formGroup]="form" (ngSubmit)="submit()">
        <h1>SmartCenter</h1>

        <label for="email">E-mail</label>
        <input id="email" type="email" formControlName="email" autocomplete="email" />

        <label for="password">Senha</label>
        <input id="password" type="password" formControlName="password" autocomplete="current-password" />

        @if (errorMessage()) {
          <p class="error">{{ errorMessage() }}</p>
        }

        <button type="submit" [disabled]="form.invalid || loading()">
          {{ loading() ? 'Entrando...' : 'Entrar' }}
        </button>
      </form>
    </main>
  `,
  styles: `
    .login { display: flex; min-height: 100vh; align-items: center; justify-content: center; }
    form { display: flex; flex-direction: column; gap: 0.5rem; width: 320px; }
    input, button { padding: 0.6rem; font-size: 1rem; }
    .error { color: #c62828; margin: 0; }
  `,
})
export class LoginComponent {
  private readonly fb = inject(FormBuilder);
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  readonly loading = signal(false);
  readonly errorMessage = signal<string | null>(null);

  readonly form = this.fb.nonNullable.group({
    email: ['', [Validators.required, Validators.email]],
    password: ['', [Validators.required]],
  });

  submit(): void {
    if (this.form.invalid || this.loading()) {
      return;
    }

    this.loading.set(true);
    this.errorMessage.set(null);

    const { email, password } = this.form.getRawValue();

    this.auth.login(email.trim(), password).subscribe({
      next: () => {
        this.loading.set(false);
        // Operador vai para o painel; cliente, para o chat.
        this.router.navigateByUrl(this.auth.homeRoute());
      },
      error: (error: HttpErrorResponse) => {
        this.loading.set(false);
        this.errorMessage.set(
          error.status === 401 || error.status === 422
            ? 'E-mail ou senha inválidos.'
            : 'Não foi possível conectar ao servidor.',
        );
      },
    });
  }
}