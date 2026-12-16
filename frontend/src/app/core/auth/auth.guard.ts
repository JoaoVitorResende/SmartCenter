import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { AuthService } from './auth.service';

export const authGuard: CanActivateFn = () => {
  const auth = inject(AuthService);
  const router = inject(Router);

  return auth.isAuthenticated() ? true : router.createUrlTree(['/login']);
};

// Só operadores entram em /operator.
export const operatorGuard: CanActivateFn = () => {
  const auth = inject(AuthService);
  const router = inject(Router);

  if (!auth.isAuthenticated()) {
    return router.createUrlTree(['/login']);
  }

  // Sessão antiga, sem papel salvo: força um novo login.
  if (auth.user()?.role === undefined) {
    auth.clearSession();
    return router.createUrlTree(['/login']);
  }

  return auth.isOperator() ? true : router.createUrlTree([auth.homeRoute()]);
};

// Só clientes entram em /chat; operador é redirecionado ao painel.
export const customerGuard: CanActivateFn = () => {
  const auth = inject(AuthService);
  const router = inject(Router);

  if (!auth.isAuthenticated()) {
    return router.createUrlTree(['/login']);
  }

  if (auth.user()?.role === undefined) {
    auth.clearSession();
    return router.createUrlTree(['/login']);
  }

  return auth.isOperator() ? router.createUrlTree(['/operator']) : true;
};