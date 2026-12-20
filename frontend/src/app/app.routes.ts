import { Routes } from '@angular/router';
import { authGuard } from './auth.guard';

export const routes: Routes = [
  { path: '', pathMatch: 'full', redirectTo: 'records' },
  { path: 'login', loadComponent: () => import('./pages/login').then((m) => m.LoginPage) },
  { path: 'register', loadComponent: () => import('./pages/register').then((m) => m.RegisterPage) },
  { path: 'records', canActivate: [authGuard], loadComponent: () => import('./pages/records').then((m) => m.RecordsPage) },
  {
    path: 'records/:id',
    canActivate: [authGuard],
    loadComponent: () => import('./pages/record-detail').then((m) => m.RecordDetailPage),
  },
  { path: 'predictions', canActivate: [authGuard], loadComponent: () => import('./pages/history').then((m) => m.HistoryPage) },
  { path: '**', redirectTo: 'records' },
];
