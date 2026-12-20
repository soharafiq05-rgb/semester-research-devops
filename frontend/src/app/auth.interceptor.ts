import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { AuthService } from './auth.service';
import { ConfigService } from './config.service';

/** Adds the bearer token to API calls and signs the user out when the API rejects it. */
export const authInterceptor: HttpInterceptorFn = (req, next) => {
  const auth = inject(AuthService);
  const config = inject(ConfigService);
  const router = inject(Router);

  const isApiCall = req.url.startsWith(config.apiBaseUrl);
  const token = auth.token;
  const request =
    isApiCall && token !== null ? req.clone({ setHeaders: { Authorization: `Bearer ${token}` } }) : req;

  return next(request).pipe(
    catchError((error: unknown) => {
      const isCredentialCall = req.url.endsWith('/api/login') || req.url.endsWith('/api/register');
      if (error instanceof HttpErrorResponse && error.status === 401 && isApiCall && !isCredentialCall) {
        auth.clear();
        void router.navigate(['/login']);
      }
      return throwError(() => error);
    }),
  );
};
