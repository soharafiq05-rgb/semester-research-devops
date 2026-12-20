import { Component, inject, input, numberAttribute, signal, effect } from '@angular/core';
import { RouterLink } from '@angular/router';
import { ApiService } from '../api.service';
import { describeError } from '../error-message';
import { BookingRecordDetail, PredictionResult } from '../models';

@Component({
  selector: 'app-record-detail',
  imports: [RouterLink],
  template: `
    <p><a routerLink="/records">&larr; Back to bookings</a></p>
    @if (error()) {
      <p class="error" role="alert">{{ error() }}</p>
    }
    @if (record(); as r) {
      <section class="card">
        <h1>Booking #{{ r.id }} &middot; {{ r.hotel }}</h1>
        <p class="muted">
          Arrival {{ r.arrival_date }} &middot; actual outcome:
          {{ r.is_canceled === null ? 'unknown' : r.is_canceled === 1 ? 'canceled' : 'not canceled' }}
        </p>
        <dl class="features">
          @for (f of featureList(r); track f[0]) {
            <div>
              <dt>{{ f[0] }}</dt>
              <dd>{{ f[1] }}</dd>
            </div>
          }
        </dl>
      </section>

      <section class="card">
        <h2>Research model</h2>
        <button type="button" class="primary" (click)="predict(r.id)" [disabled]="predicting()">
          {{ predicting() ? 'Predicting…' : 'Run cancellation prediction' }}
        </button>
        @if (predictError()) {
          <p class="error" role="alert">{{ predictError() }}</p>
        }
        @if (result(); as p) {
          <div class="result" [class.risk]="p.prediction === 1" role="status">
            <strong data-testid="label">{{ p.label }}</strong>
            <span>
              Cancellation probability: {{ (p.probabilities.canceled * 100).toFixed(1) }}% &middot; not canceled:
              {{ (p.probabilities.not_canceled * 100).toFixed(1) }}%
            </span>
            <meter min="0" max="1" [value]="p.probabilities.canceled" aria-label="Cancellation probability"></meter>
            <small>{{ p.disclaimer }}</small>
          </div>
          <div class="result" [class.risk]="p.decision.act">
            <strong data-testid="decision">
              Value-aware decision: {{ p.decision.act ? 'act on this booking' : 'no action needed' }}
            </strong>
            <span>
              Booking value &euro;{{ p.decision.booking_value.toFixed(2) }} &middot; revenue at risk &euro;{{
                p.decision.revenue_at_risk.toFixed(2)
              }}
            </span>
            <span>This booking's threshold: {{ (p.decision.threshold * 100).toFixed(1) }}%</span>
            @if (p.decision.constant_rule; as c) {
              <span>
                Constant rule (same {{ (c.threshold * 100).toFixed(1) }}% threshold for the whole hotel):
                {{ c.act ? 'act' : 'no action' }}
              </span>
            }
            <small>
              Assumed costs: {{ (p.decision.r * 100).toFixed(0) }}% of revenue lost per missed cancellation, &euro;{{
                p.decision.k
              }}
              per unnecessary intervention.
            </small>
          </div>
        }
      </section>
    } @else if (!error()) {
      <p>Loading…</p>
    }
  `,
})
export class RecordDetailPage {
  private readonly api = inject(ApiService);

  /** Route parameter :id (bound through withComponentInputBinding). */
  readonly id = input.required({ transform: numberAttribute });

  protected readonly record = signal<BookingRecordDetail | null>(null);
  protected readonly result = signal<PredictionResult | null>(null);
  protected readonly error = signal('');
  protected readonly predictError = signal('');
  protected readonly predicting = signal(false);

  constructor() {
    effect(() => {
      const id = this.id();
      this.record.set(null);
      this.result.set(null);
      this.api.getRecord(id).subscribe({
        next: (r) => this.record.set(r),
        error: (e: unknown) => this.error.set(describeError(e)),
      });
    });
  }

  protected featureList(r: BookingRecordDetail): [string, string | number][] {
    return Object.entries(r.features);
  }

  protected predict(id: number): void {
    this.predicting.set(true);
    this.predictError.set('');
    this.api.predictRecord(id).subscribe({
      next: (res) => {
        this.result.set(res);
        this.predicting.set(false);
      },
      error: (e: unknown) => {
        this.predictError.set(describeError(e));
        this.predicting.set(false);
      },
    });
  }
}
