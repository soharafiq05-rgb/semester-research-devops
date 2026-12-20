import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { AuthService } from './auth.service';
import { ConfigService } from './config.service';

describe('AuthService', () => {
  let http: HttpTestingController;
  let auth: AuthService;
  const base = 'http://localhost:8080';

  beforeEach(() => {
    localStorage.clear();
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
    auth = TestBed.inject(AuthService);
  });

  afterEach(() => http.verify());

  it('is signed out initially', () => {
    expect(auth.isLoggedIn()).toBe(false);
    expect(auth.token).toBeNull();
  });

  it('stores the token and user after a successful login', () => {
    auth.login('a@b.co', 'secret-pass').subscribe();
    const req = http.expectOne(`${base}/api/login`);
    expect(req.request.method).toBe('POST');
    expect(req.request.body).toEqual({ email: 'a@b.co', password: 'secret-pass' });
    req.flush({ token: 'tok123', token_type: 'Bearer', expires_in: 3600, user: { id: 1, email: 'a@b.co', name: 'Ann' } });

    expect(auth.isLoggedIn()).toBe(true);
    expect(auth.token).toBe('tok123');
    expect(auth.user()?.name).toBe('Ann');
    expect(localStorage.getItem('hotel.token')).toBe('tok123');
  });

  it('clears the session on logout and tells the server', () => {
    auth.login('a@b.co', 'secret-pass').subscribe();
    http.expectOne(`${base}/api/login`).flush({
      token: 'tok123', token_type: 'Bearer', expires_in: 3600, user: { id: 1, email: 'a@b.co', name: 'Ann' },
    });

    auth.logout();

    http.expectOne(`${base}/api/logout`).flush({ status: 'logged out' });
    expect(auth.isLoggedIn()).toBe(false);
    expect(localStorage.getItem('hotel.token')).toBeNull();
  });

  it('uses the API base URL from the runtime config', async () => {
    const config = TestBed.inject(ConfigService);
    const loading = config.load();
    http.expectOne('config.json').flush({ apiBaseUrl: 'http://203.0.113.10:8080/' });
    await loading;

    expect(config.apiBaseUrl).toBe('http://203.0.113.10:8080');
  });

  it('keeps the default API URL when config.json is missing', async () => {
    const config = TestBed.inject(ConfigService);
    const loading = config.load();
    http.expectOne('config.json').flush('missing', { status: 404, statusText: 'Not Found' });
    await loading;

    expect(config.apiBaseUrl).toBe(base);
  });
});
