import { Component, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { ApiService } from '../api.service';
import { describeError } from '../error-message';
import { PredictionHistoryItem } from '../models';

@Component({
  selector: 'app-history',
  imports: [RouterLink],
  template: `
    <section class="card">
      <h1>My predictions</h1>
      @if (error()) {
        <p class="error" role="alert">{{ error() }}</p>
      }
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>#</th>
              <th>Booking</th>
              <th>Result</th>
              <th class="num">P(cancel)</th>
              <th>When (UTC)</th>
            </tr>
          </thead>
          <tbody>
            @for (p of items(); track p.id) {
              <tr>
                <td>{{ p.id }}</td>
                <td>
                  @if (p.record_id !== null) {
                    <a [routerLink]="['/records', p.record_id]">#{{ p.record_id }}</a>
                  } @else {
                    custom input
                  }
                </td>
                <td>{{ p.prediction === 1 ? 'Likely to cancel' : 'Not likely to cancel' }}</td>
                <td class="num">{{ (p.probabilities.canceled * 100).toFixed(1) }}%</td>
                <td>{{ p.created_at }}</td>
              </tr>
            } @empty {
              <tr>
                <td colspan="5">No predictions yet. Open a booking and run the model.</td>
              </tr>
            }
          </tbody>
        </table>
      </div>
    </section>
  `,
})
export class HistoryPage {
  private readonly api = inject(ApiService);
  protected readonly items = signal<PredictionHistoryItem[]>([]);
  protected readonly error = signal('');

  constructor() {
    this.api.history().subscribe({
      next: (items) => this.items.set(items),
      error: (e: unknown) => this.error.set(describeError(e)),
    });
  }
}
