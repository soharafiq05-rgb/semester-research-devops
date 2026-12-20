import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { ConfigService } from './config.service';
import { BookingRecordDetail, PredictionHistoryItem, PredictionResult, RecordPage } from './models';

@Injectable({ providedIn: 'root' })
export class ApiService {
  private readonly http = inject(HttpClient);
  private readonly config = inject(ConfigService);

  private url(path: string): string {
    return `${this.config.apiBaseUrl}${path}`;
  }

  listRecords(page: number, perPage: number, hotel: string): Observable<RecordPage> {
    let params = new HttpParams().set('page', page).set('per_page', perPage);
    if (hotel !== '') {
      params = params.set('hotel', hotel);
    }
    return this.http.get<RecordPage>(this.url('/api/records'), { params });
  }

  getRecord(id: number): Observable<BookingRecordDetail> {
    return this.http.get<BookingRecordDetail>(this.url(`/api/records/${id}`));
  }

  predictRecord(id: number): Observable<PredictionResult> {
    return this.http.post<PredictionResult>(this.url(`/api/records/${id}/predict`), {});
  }

  history(): Observable<PredictionHistoryItem[]> {
    return this.http
      .get<{ items: PredictionHistoryItem[] }>(this.url('/api/predictions'))
      .pipe(map((res) => res.items));
  }

  mlHealth(): Observable<{ status: string }> {
    return this.http.get<{ status: string }>(this.url('/api/ml/health'));
  }
}
