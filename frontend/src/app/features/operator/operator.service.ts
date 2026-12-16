import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { environment } from '../../../environments/environment';

export type TicketStatus = 'pending_triage' | 'open' | 'assigned' | 'resolved' | 'closed';

export interface Ticket {
  id: number;
  conversation_id: number;
  category_id: number | null;
  department_id: number;
  operator_id: number | null;
  confidence: string | number | null;
  status: TicketStatus;
  created_at: string;
}

// Payload dos eventos de tempo real: só id é garantido, o resto varia por evento.
export interface TicketEvent {
  id: number;
  conversation_id?: number;
  category_id?: number | null;
  department_id?: number;
  operator_id?: number | null;
  confidence?: string | number | null;
  status?: TicketStatus;
}

export const STATUS_LABELS: Record<TicketStatus, string> = {
  pending_triage: 'Em triagem',
  open: 'Aberto',
  assigned: 'Em atendimento',
  resolved: 'Resolvido',
  closed: 'Fechado',
};

@Injectable({ providedIn: 'root' })
export class OperatorService {
  private readonly http = inject(HttpClient);

  getTickets(status: TicketStatus | ''): Observable<Ticket[]> {
    // Só envia o parâmetro quando há filtro (valor undefined não é aceito pelo HttpClient).
    const params: Record<string, string> = {};

    if (status !== '') {
      params['status'] = status;
    }

    return this.http
      .get<Ticket[] | { data?: Ticket[] }>(`${environment.apiUrl}/operator/tickets`, { params })
      .pipe(map((response) => this.toList<Ticket>(response)));
  }

  getTicket(id: number): Observable<Ticket> {
    return this.http
      .get<Ticket | { data?: Ticket }>(`${environment.apiUrl}/operator/tickets/${id}`)
      .pipe(map((response) => this.toItem<Ticket>(response)));
  }

  assign(id: number): Observable<Ticket> {
    return this.http
      .post<Ticket | { data?: Ticket }>(`${environment.apiUrl}/operator/tickets/${id}/assign`, {})
      .pipe(map((response) => this.toItem<Ticket>(response)));
  }

  updateStatus(id: number, status: 'assigned' | 'resolved' | 'closed'): Observable<Ticket> {
    return this.http
      .patch<Ticket | { data?: Ticket }>(`${environment.apiUrl}/operator/tickets/${id}/status`, {
        status,
      })
      .pipe(map((response) => this.toItem<Ticket>(response)));
  }

  // Aceita array puro ou objeto { data: [...] } (paginação do Laravel).
  private toList<T>(response: T[] | { data?: T[] } | null | undefined): T[] {
    if (Array.isArray(response)) {
      return response;
    }

    if (response && Array.isArray(response.data)) {
      return response.data;
    }

    return [];
  }

  private toItem<T>(response: T | { data?: T }): T {
    const wrapped = response as { data?: T };

    return wrapped.data ?? (response as T);
  }
}