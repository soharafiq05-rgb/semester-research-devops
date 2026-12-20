import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { RecordDetailPage } from './record-detail';

describe('RecordDetailPage', () => {
  const base = 'http://localhost:8080';

  it('shows the booking and the model result after clicking predict', async () => {
    TestBed.configureTestingModule({
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()],
    });
    const ctrl = TestBed.inject(HttpTestingController);
    const fixture = TestBed.createComponent(RecordDetailPage);
    fixture.componentRef.setInput('id', '3');
    await fixture.whenStable();

    ctrl.expectOne(`${base}/api/records/3`).flush({
      id: 3, hotel: 'City Hotel', lead_time: 10, arrival_date: '2016-May-04', adr: 95.5, is_canceled: 1,
      features: { hotel: 'City Hotel', lead_time: 10 },
    });
    await fixture.whenStable();
    const el = fixture.nativeElement as HTMLElement;
    expect(el.textContent).toContain('Booking #3');
    expect(el.textContent).toContain('lead_time');

    (el.querySelector('button.primary') as HTMLButtonElement).click();
    ctrl.expectOne(`${base}/api/records/3/predict`).flush({
      id: 1, record_id: 3, prediction: 1, label: 'Likely to cancel',
      probabilities: { not_canceled: 0.12, canceled: 0.88 }, disclaimer: 'Research prototype',
      decision: {
        act: true, threshold: 0.143, booking_value: 300, revenue_at_risk: 150,
        constant_rule: { act: true, threshold: 0.147 }, r: 0.5, k: 25,
      },
    });
    await fixture.whenStable();

    expect(el.querySelector('[data-testid="label"]')?.textContent).toBe('Likely to cancel');
    expect(el.textContent).toContain('88.0%');
    expect(el.querySelector('[data-testid="decision"]')?.textContent).toContain('act on this booking');
    expect(el.textContent).toContain('14.3%');
    ctrl.verify();
  });
});
