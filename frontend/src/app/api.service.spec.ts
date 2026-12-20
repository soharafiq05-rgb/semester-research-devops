import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { ApiService } from './api.service';

describe('ApiService', () => {
  let api: ApiService;
  let ctrl: HttpTestingController;
  const base = 'http://localhost:8080';

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    api = TestBed.inject(ApiService);
    ctrl = TestBed.inject(HttpTestingController);
  });

  afterEach(() => ctrl.verify());

  it('lists records with paging and the hotel filter', () => {
    api.listRecords(2, 15, 'City Hotel').subscribe((page) => expect(page.total).toBe(31));

    const req = ctrl.expectOne((r) => r.url === `${base}/api/records`);
    expect(req.request.params.get('page')).toBe('2');
    expect(req.request.params.get('per_page')).toBe('15');
    expect(req.request.params.get('hotel')).toBe('City Hotel');
    req.flush({ items: [], page: 2, per_page: 15, total: 31 });
  });

  it('omits the hotel parameter when no filter is selected', () => {
    api.listRecords(1, 15, '').subscribe();

    const req = ctrl.expectOne((r) => r.url === `${base}/api/records`);
    expect(req.request.params.has('hotel')).toBe(false);
    req.flush({ items: [], page: 1, per_page: 15, total: 0 });
  });

  it('requests a prediction for a record', () => {
    api.predictRecord(7).subscribe((res) => expect(res.label).toBe('Not likely to cancel'));

    const req = ctrl.expectOne(`${base}/api/records/7/predict`);
    expect(req.request.method).toBe('POST');
    req.flush({
      id: 1, record_id: 7, prediction: 0, label: 'Not likely to cancel',
      probabilities: { not_canceled: 0.9, canceled: 0.1 }, disclaimer: 'x',
    });
  });

  it('unwraps the prediction history', () => {
    api.history().subscribe((items) => expect(items.length).toBe(1));

    ctrl.expectOne(`${base}/api/predictions`).flush({
      items: [{ id: 1, record_id: 7, prediction: 0, probabilities: { not_canceled: 0.9, canceled: 0.1 }, created_at: 't' }],
    });
  });
});
