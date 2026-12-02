import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { environment } from '../../../environments/environment';

export interface Message {
  id: number;
  conversation_id: number;
  sender_id: number;
  sender_type: string;
  content: string;
  created_at: string;
}

export interface Conversation {
  id: number;
  user_id: number;
  operator_id: number | null;
  department_id: number | null;
  status: string;
  created_at: string;
  updated_at: string;
  messages?: Message[];
}

@Injectable({ providedIn: 'root' })
export class ChatService {
  private readonly http = inject(HttpClient);

  getConversations(): Observable<Conversation[]> {
    return this.http
      .get<Conversation[] | { data?: Conversation[] }>(`${environment.apiUrl}/conversations`)
      .pipe(map((response) => this.toList<Conversation>(response)));
  }

  createConversation(content: string): Observable<Conversation> {
    return this.http
      .post<Conversation | { data?: Conversation }>(`${environment.apiUrl}/conversations`, {
        content,
      })
      .pipe(map((response) => this.toItem<Conversation>(response)));
  }

  getMessages(conversationId: number): Observable<Message[]> {
    return this.http
      .get<Message[] | { data?: Message[] }>(
        `${environment.apiUrl}/conversations/${conversationId}/messages`,
      )
      .pipe(map((response) => this.toList<Message>(response)));
  }

  sendMessage(conversationId: number, content: string): Observable<Message> {
    return this.http
      .post<Message | { data?: Message }>(
        `${environment.apiUrl}/conversations/${conversationId}/messages`,
        { content },
      )
      .pipe(map((response) => this.toItem<Message>(response)));
  }

  // Aceita array puro ou objeto { data: [...] }; qualquer outra coisa vira lista vazia.
  private toList<T>(response: T[] | { data?: T[] } | null | undefined): T[] {
    if (Array.isArray(response)) {
      return response;
    }

    if (response && Array.isArray(response.data)) {
      return response.data;
    }

    return [];
  }

  // Aceita o objeto direto ou embrulhado em { data: {...} }.
  private toItem<T>(response: T | { data?: T }): T {
    const wrapped = response as { data?: T };

    return wrapped.data ?? (response as T);
  }
}