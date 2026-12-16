import { Routes } from '@angular/router';
import { customerGuard, operatorGuard } from './core/auth/auth.guard';

export const routes: Routes = [
  { path: '', pathMatch: 'full', redirectTo: 'chat' },
  {
    path: 'login',
    loadComponent: () =>
      import('./features/auth/login/login.component').then((m) => m.LoginComponent),
  },
  {
    path: 'chat',
    canActivate: [customerGuard],
    loadComponent: () => import('./features/chat/chat.component').then((m) => m.ChatComponent),
  },
  {
    path: 'operator',
    canActivate: [operatorGuard],
    loadComponent: () =>
      import('./features/operator/operator-tickets/operator-tickets.component').then(
        (m) => m.OperatorTicketsComponent,
      ),
  },
  {
    path: 'operator/tickets/:ticketId',
    canActivate: [operatorGuard],
    loadComponent: () =>
      import('./features/operator/operator-attendance/operator-attendance.component').then(
        (m) => m.OperatorAttendanceComponent,
      ),
  },
  { path: '**', redirectTo: 'chat' },
];