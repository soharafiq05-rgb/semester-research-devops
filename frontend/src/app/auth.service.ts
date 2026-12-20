import { HttpClient } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { Observable, tap } from 'rxjs';
import { ConfigService } from './config.service';
import { LoginResponse, User } from './models';

const TOKEN_KEY = 'hotel.token';
const USER_KEY = 'hotel.user';

function readStorage(key: string): string | null {
  try {
    return localStorage.getItem(key);
  } catch {
    return null;
  }
}

function writeStorage(key: string, value: string | null): void {
  try {
    if (value === null) {
      localStorage.removeItem(key);
    } else {
      localStorage.setItem(key, value);
    }
  } catch {
    // storage unavailable (private mode): session simply will not persist
  }
}

@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);
  private readonly config = inject(ConfigService);

  private readonly tokenState = signal<string | null>(readStorage(TOKEN_KEY));
  private readonly userState = signal<User | null>(this.readUser());

  readonly user = this.userState.asReadonly();
  readonly isLoggedIn = computed(() => this.tokenState() !== null && this.userState() !== null);

  get token(): string | null {
    return this.tokenState();
  }

  register(name: string, email: string, password: string): Observable<User> {
    return this.http.post<User>(`${this.config.apiBaseUrl}/api/register`, { name, email, password });
  }

  login(email: string, password: string): Observable<LoginResponse> {
    return this.http
      .post<LoginResponse>(`${this.config.apiBaseUrl}/api/login`, { email, password })
      .pipe(
        tap((res) => {
          writeStorage(TOKEN_KEY, res.token);
          writeStorage(USER_KEY, JSON.stringify(res.user));
          this.tokenState.set(res.token);
          this.userState.set(res.user);
        }),
      );
  }

  logout(): void {
    if (this.tokenState() !== null) {
      // fire-and-forget: invalidate the token on the server as well
      this.http.post(`${this.config.apiBaseUrl}/api/logout`, {}).subscribe({ error: () => undefined });
    }
    this.clear();
  }

  /** Forget the session locally (used when the server says the token is no longer valid). */
  clear(): void {
    writeStorage(TOKEN_KEY, null);
    writeStorage(USER_KEY, null);
    this.tokenState.set(null);
    this.userState.set(null);
  }

  private readUser(): User | null {
    const raw = readStorage(USER_KEY);
    if (raw === null) {
      return null;
    }
    try {
      return JSON.parse(raw) as User;
    } catch {
      return null;
    }
  }
}
