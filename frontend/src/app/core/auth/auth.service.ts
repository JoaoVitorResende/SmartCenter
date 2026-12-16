import { HttpClient } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { Observable, tap } from 'rxjs';
import { environment } from '../../../environments/environment';

export type UserRole = 'customer' | 'operator' | 'admin';

export interface User {
  id: number;
  name: string;
  email: string;
  // Sessões salvas antes da Fase 6 não têm estes campos.
  role?: UserRole;
  operator_id?: number | null;
  department_id?: number | null;
}

export interface LoginResponse {
  token: string;
  user: User;
}

const TOKEN_KEY = 'smartcenter_token';
const USER_KEY = 'smartcenter_user';

@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);

  private readonly tokenSignal = signal<string | null>(localStorage.getItem(TOKEN_KEY));
  private readonly userSignal = signal<User | null>(this.readStoredUser());

  readonly user = this.userSignal.asReadonly();
  readonly isAuthenticated = computed(() => this.tokenSignal() !== null);
  readonly isOperator = computed(() => this.userSignal()?.role === 'operator');

  getToken(): string | null {
    return this.tokenSignal();
  }

  // Rota inicial de cada papel.
  homeRoute(): string {
    return this.isOperator() ? '/operator' : '/chat';
  }

  login(email: string, password: string): Observable<LoginResponse> {
    return this.http
      .post<LoginResponse>(`${environment.apiUrl}/login`, { email, password })
      .pipe(tap((response) => this.saveSession(response)));
  }

  logout(): void {
    // Limpa a sessão local primeiro; a chamada à API é só para invalidar o token no servidor.
    this.http.post(`${environment.apiUrl}/logout`, {}).subscribe({ error: () => {} });
    this.clearSession();
  }

  clearSession(): void {
    localStorage.removeItem(TOKEN_KEY);
    localStorage.removeItem(USER_KEY);
    this.tokenSignal.set(null);
    this.userSignal.set(null);
  }

  private saveSession(response: LoginResponse): void {
    if (!response?.token) {
      return;
    }
    localStorage.setItem(TOKEN_KEY, response.token);
    localStorage.setItem(USER_KEY, JSON.stringify(response.user ?? null));
    this.tokenSignal.set(response.token);
    this.userSignal.set(response.user ?? null);
  }

  private readStoredUser(): User | null {
    const raw = localStorage.getItem(USER_KEY);
    if (!raw) {
      return null;
    }
    try {
      return JSON.parse(raw) as User | null;
    } catch {
      return null;
    }
  }
}