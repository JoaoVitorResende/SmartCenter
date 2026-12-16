import { HttpErrorResponse } from '@angular/common/http';
import { DatePipe } from '@angular/common';
import { Component, OnDestroy, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router } from '@angular/router';
import { AuthService } from '../../../core/auth/auth.service';
import { RealtimeService } from '../../../core/realtime/realtime.service';
import {
  OperatorService,
  STATUS_LABELS,
  Ticket,
  TicketEvent,
  TicketStatus,
} from '../operator.service';

@Component({
  selector: 'app-operator-tickets',
  standalone: true,
  imports: [FormsModule, DatePipe],
  template: `
    <div class="panel">
      <header class="top">
        <div>
          <h1>Atendimentos</h1>
          @if (authService.user(); as currentUser) {
            <span class="user">{{ currentUser.name }}</span>
          }
        </div>

        <div class="actions">
          <select [ngModel]="statusFilter" (ngModelChange)="onFilter($event)">
            <option value="">Todos os status</option>
            <option value="pending_triage">Em triagem</option>
            <option value="open">Abertos</option>
            <option value="assigned">Em atendimento</option>
            <option value="resolved">Resolvidos</option>
            <option value="closed">Fechados</option>
          </select>
          <button class="logout" type="button" (click)="logout()">Sair</button>
        </div>
      </header>

      @if (error()) {
        <p class="error">{{ error() }}</p>
      }

      @if (tickets().length === 0) {
        <p class="empty">Nenhum ticket encontrado.</p>
      }

      <div class="list">
        @for (ticket of tickets(); track ticket.id) {
          <div class="card">
            <div class="info">
              <strong>Ticket #{{ ticket.id }}</strong>
              <span class="badge" [attr.data-status]="ticket.status">
                {{ label(ticket.status) }}
              </span>
              <small>
                Conversa #{{ ticket.conversation_id }}
                @if (ticket.confidence !== null) {
                  · confiança {{ ticket.confidence }}
                }
                · {{ ticket.created_at | date: 'dd/MM/yyyy HH:mm' }}
              </small>
            </div>

            <div class="buttons">
              @if (canAssign(ticket)) {
                <button type="button" [disabled]="busyId() !== null" (click)="assign(ticket)">
                  Assumir
                </button>
              } @else if (isMine(ticket)) {
                <button type="button" (click)="open(ticket)">Abrir atendimento</button>
              } @else if (ticket.operator_id !== null) {
                <small>Com outro operador</small>
              }
            </div>
          </div>
        }
      </div>
    </div>
  `,
  styles: [
    `
      .panel { max-width: 900px; margin: 0 auto; padding: 24px; font-family: sans-serif; }
      .top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; }
      .top h1 { margin: 0; font-size: 22px; }
      .user { color: #555; font-size: 14px; }
      .actions { display: flex; gap: 8px; }
      .actions select, .actions button { padding: 8px 12px; }
      .logout { background: #fff; border: 1px solid #c62828; color: #c62828; border-radius: 6px; cursor: pointer; }
      .error { color: #c62828; }
      .empty { color: #888; text-align: center; margin-top: 40px; }
      .list { display: flex; flex-direction: column; gap: 8px; }
      .card { display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border: 1px solid #ddd; border-radius: 8px; }
      .info { display: flex; flex-direction: column; gap: 4px; }
      .info small { color: #777; }
      .badge { display: inline-block; width: fit-content; padding: 2px 8px; border-radius: 10px; font-size: 12px; background: #eee; }
      .badge[data-status='open'] { background: #e8f0fe; color: #1a73e8; }
      .badge[data-status='assigned'] { background: #fff4e5; color: #b26a00; }
      .badge[data-status='resolved'] { background: #e6f4ea; color: #1e7e34; }
      .badge[data-status='pending_triage'] { background: #fce8e6; color: #c62828; }
      .buttons button { padding: 8px 16px; background: #1a73e8; color: #fff; border: 0; border-radius: 6px; cursor: pointer; }
      .buttons button:disabled { opacity: 0.6; cursor: default; }
    `,
  ],
})
export class OperatorTicketsComponent implements OnInit, OnDestroy {
  private readonly operatorService = inject(OperatorService);
  private readonly realtimeService = inject(RealtimeService);
  private readonly router = inject(Router);
  readonly authService = inject(AuthService);

  readonly tickets = signal<Ticket[]>([]);
  readonly error = signal<string | null>(null);
  readonly busyId = signal<number | null>(null);

  statusFilter: TicketStatus | '' = '';

  ngOnInit(): void {
    this.load();
    this.listenDepartment();
  }

  ngOnDestroy(): void {
    this.realtimeService.leaveDepartment();
  }

  label(status: TicketStatus): string {
    return STATUS_LABELS[status] ?? status;
  }

  // Só tickets sem dono e ainda não atendidos podem ser assumidos.
  canAssign(ticket: Ticket): boolean {
    return (
      ticket.operator_id === null && (ticket.status === 'open' || ticket.status === 'pending_triage')
    );
  }

  isMine(ticket: Ticket): boolean {
    const myOperatorId = this.authService.user()?.operator_id ?? null;

    return myOperatorId !== null && ticket.operator_id === myOperatorId;
  }

  onFilter(value: TicketStatus | ''): void {
    this.statusFilter = value;
    this.load();
  }

  open(ticket: Ticket): void {
    this.router.navigate(['/operator', 'tickets', ticket.id]);
  }

  assign(ticket: Ticket): void {
    if (this.busyId() !== null) {
      return;
    }

    this.busyId.set(ticket.id);
    this.error.set(null);

    this.operatorService.assign(ticket.id).subscribe({
      next: (assigned) => {
        this.busyId.set(null);
        this.router.navigate(['/operator', 'tickets', assigned.id]);
      },
      error: (err: HttpErrorResponse) => {
        this.busyId.set(null);

        if (err.status === 409) {
          this.error.set('Outro operador já assumiu este ticket.');
        } else if (err.status === 403) {
          this.error.set('Este ticket pertence a outro departamento.');
        } else {
          this.error.set('Não foi possível assumir o ticket.');
        }

        // Recarrega para refletir o estado real.
        this.load();
      },
    });
  }

  private load(): void {
    this.operatorService.getTickets(this.statusFilter).subscribe({
      next: (list) => this.tickets.set(list),
      error: () => this.error.set('Não foi possível carregar os tickets.'),
    });
  }

  private listenDepartment(): void {
    const departmentId = this.authService.user()?.department_id ?? null;

    if (departmentId === null) {
      return;
    }

    this.realtimeService.subscribeDepartment(departmentId, {
      onCreated: (event) => this.addTicket(event),
      onAssigned: (event) => this.applyChange(event),
      onUpdated: (event) => this.applyChange(event),
    });
  }

  private matchesFilter(status: TicketStatus): boolean {
    return this.statusFilter === '' || this.statusFilter === status;
  }

  private addTicket(event: TicketEvent): void {
    if (
      event.status === undefined ||
      event.conversation_id === undefined ||
      event.department_id === undefined
    ) {
      return;
    }

    if (!this.matchesFilter(event.status)) {
      return;
    }

    const ticket: Ticket = {
      id: event.id,
      conversation_id: event.conversation_id,
      category_id: event.category_id ?? null,
      department_id: event.department_id,
      operator_id: null,
      confidence: event.confidence ?? null,
      status: event.status,
      created_at: new Date().toISOString(),
    };

    this.tickets.update((list) => {
      const alreadyExists = list.some((item) => item.id === ticket.id);

      return alreadyExists ? list : [ticket, ...list];
    });
  }

  // TicketAssigned e TicketUpdated só trazem o que mudou; o resto da linha é mantido.
  private applyChange(event: TicketEvent): void {
    this.tickets.update((list) =>
      list
        .map((item) =>
          item.id === event.id
            ? {
                ...item,
                operator_id: event.operator_id !== undefined ? event.operator_id : item.operator_id,
                status: event.status ?? item.status,
              }
            : item,
        )
        .filter((item) => this.matchesFilter(item.status)),
    );
  }

  logout(): void {
    this.realtimeService.disconnect();
    this.authService.logout();
    this.router.navigate(['/login']);
  }
}