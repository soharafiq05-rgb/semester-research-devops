import { Component, computed, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { ApiService } from '../api.service';
import { describeError } from '../error-message';
import { BookingRecord } from '../models';

@Component({
  selector: 'app-records',
  imports: [RouterLink],
  template: `
    <section class="card">
      <h1>Booking catalogue</h1>
      <p class="muted">Sample of the Hotel Booking Demand dataset. Open a booking to run the research model on it.</p>

      <div class="toolbar">
        <label for="hotel">Hotel</label>
        <select id="hotel" (change)="setHotel($any($event.target).value)">
          <option value="">All hotels</option>
          <option value="City Hotel">City Hotel</option>
          <option value="Resort Hotel">Resort Hotel</option>
        </select>
        <span class="muted">{{ total() }} bookings</span>
      </div>

      @if (error()) {
        <p class="error" role="alert">{{ error() }}</p>
      }
      @if (loading()) {
        <p>Loading…</p>
      } @else {
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>ID</th>
                <th>Hotel</th>
                <th>Arrival</th>
                <th class="num">Lead time (days)</th>
                <th class="num">Daily rate</th>
                <th>Actual outcome</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              @for (r of items(); track r.id) {
                <tr>
                  <td>{{ r.id }}</td>
                  <td>{{ r.hotel }}</td>
                  <td>{{ r.arrival_date }}</td>
                  <td class="num">{{ r.lead_time }}</td>
                  <td class="num">{{ r.adr }}</td>
                  <td>{{ outcome(r) }}</td>
                  <td><a [routerLink]="['/records', r.id]">Details</a></td>
                </tr>
              } @empty {
                <tr>
                  <td colspan="7">No bookings found.</td>
                </tr>
              }
            </tbody>
          </table>
        </div>
        <div class="toolbar">
          <button type="button" (click)="go(-1)" [disabled]="page() <= 1">Previous</button>
          <span>Page {{ page() }} of {{ pages() }}</span>
          <button type="button" (click)="go(1)" [disabled]="page() >= pages()">Next</button>
        </div>
      }
    </section>
  `,
})
export class RecordsPage {
  private readonly api = inject(ApiService);
  private readonly perPage = 15;

  protected readonly items = signal<BookingRecord[]>([]);
  protected readonly total = signal(0);
  protected readonly page = signal(1);
  protected readonly hotel = signal('');
  protected readonly loading = signal(true);
  protected readonly error = signal('');
  protected readonly pages = computed(() => Math.max(1, Math.ceil(this.total() / this.perPage)));

  constructor() {
    this.load();
  }

  protected setHotel(value: string): void {
    this.hotel.set(value);
    this.page.set(1);
    this.load();
  }

  protected go(delta: number): void {
    this.page.update((p) => p + delta);
    this.load();
  }

  protected outcome(r: BookingRecord): string {
    if (r.is_canceled === null) {
      return 'Unknown';
    }
    return r.is_canceled === 1 ? 'Canceled' : 'Not canceled';
  }

  private load(): void {
    this.loading.set(true);
    this.error.set('');
    this.api.listRecords(this.page(), this.perPage, this.hotel()).subscribe({
      next: (res) => {
        this.items.set(res.items);
        this.total.set(res.total);
        this.loading.set(false);
      },
      error: (e: unknown) => {
        this.error.set(describeError(e));
        this.loading.set(false);
      },
    });
  }
}
