import { Component, inject } from '@angular/core';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { AuthService } from './auth.service';

@Component({
  selector: 'app-root',
  imports: [RouterOutlet, RouterLink, RouterLinkActive],
  template: `
    <header class="topbar">
      <a class="brand" routerLink="/records">Hotel Cancellation Research</a>
      <nav aria-label="Main">
        @if (auth.isLoggedIn()) {
          <a routerLink="/records" routerLinkActive="active">Bookings</a>
          <a routerLink="/predictions" routerLinkActive="active">My predictions</a>
          <span class="who">{{ auth.user()?.name }}</span>
          <button type="button" class="link" (click)="logout()">Log out</button>
        } @else {
          <a routerLink="/login" routerLinkActive="active">Log in</a>
          <a routerLink="/register" routerLinkActive="active">Register</a>
        }
      </nav>
    </header>
    <main class="page">
      <router-outlet />
    </main>
    <footer class="foot">Research prototype (Hotel Booking Demand dataset). Not for real booking decisions.</footer>
  `,
})
export class App {
  protected readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  protected logout(): void {
    this.auth.logout();
    void this.router.navigate(['/login']);
  }
}
