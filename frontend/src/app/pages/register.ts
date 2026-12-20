import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { AuthService } from '../auth.service';
import { describeError } from '../error-message';

@Component({
  selector: 'app-register',
  imports: [ReactiveFormsModule, RouterLink],
  template: `
    <section class="card narrow">
      <h1>Create an account</h1>
      <form [formGroup]="form" (ngSubmit)="submit()">
        <label for="name">Name</label>
        <input id="name" type="text" formControlName="name" autocomplete="name" />
        <label for="email">Email</label>
        <input id="email" type="email" formControlName="email" autocomplete="username" />
        <label for="password">Password (at least 8 characters)</label>
        <input id="password" type="password" formControlName="password" autocomplete="new-password" />
        @if (error()) {
          <p class="error" role="alert">{{ error() }}</p>
        }
        <button type="submit" class="primary" [disabled]="form.invalid || busy()">
          {{ busy() ? 'Creating…' : 'Register' }}
        </button>
      </form>
      <p>Already registered? <a routerLink="/login">Log in</a></p>
    </section>
  `,
})
export class RegisterPage {
  private readonly fb = inject(FormBuilder);
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  protected readonly busy = signal(false);
  protected readonly error = signal('');
  protected readonly form = this.fb.nonNullable.group({
    name: ['', [Validators.required, Validators.maxLength(100)]],
    email: ['', [Validators.required, Validators.email]],
    password: ['', [Validators.required, Validators.minLength(8)]],
  });

  protected submit(): void {
    if (this.form.invalid) {
      return;
    }
    this.busy.set(true);
    this.error.set('');
    const { name, email, password } = this.form.getRawValue();
    this.auth.register(name, email, password).subscribe({
      next: () =>
        this.auth.login(email, password).subscribe({
          next: () => void this.router.navigate(['/records']),
          error: (e: unknown) => {
            this.error.set(describeError(e));
            this.busy.set(false);
          },
        }),
      error: (e: unknown) => {
        this.error.set(describeError(e));
        this.busy.set(false);
      },
    });
  }
}
