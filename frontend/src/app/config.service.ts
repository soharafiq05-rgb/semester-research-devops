import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { firstValueFrom } from 'rxjs';

/** Runtime configuration: the same built image runs on a laptop and on AWS (see config.json). */
@Injectable({ providedIn: 'root' })
export class ConfigService {
  private readonly http = inject(HttpClient);
  private baseUrl = 'http://localhost:8080';

  get apiBaseUrl(): string {
    return this.baseUrl;
  }

  async load(): Promise<void> {
    try {
      const cfg = await firstValueFrom(this.http.get<{ apiBaseUrl?: string }>('config.json'));
      if (cfg.apiBaseUrl) {
        this.baseUrl = cfg.apiBaseUrl.replace(/\/+$/, '');
      }
    } catch {
      // keep the default when config.json is missing (e.g. during unit tests)
    }
  }
}
