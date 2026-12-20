import { HttpClient, provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { AuthService } from './auth.service';
import { authInterceptor } from './auth.interceptor';

describe('authInterceptor', () => {
  let http: HttpClient;
  let ctrl: HttpTestingController;
  const base = 'http://localhost:8080';

  beforeEach(() => {
    localStorage.clear();
    localStorage.setItem('hotel.token', 'abc');
    localStorage.setItem('hotel.user', JSON.stringify({ id: 1, email: 'a@b.co', name: 'Ann' }));
    TestBed.configureTestingModule({
      providers: [
        provideRouter([]),
        provideHttpClient(withInterceptors([authInterceptor])),
        provideHttpClientTesting(),
      ],
    });
    http = TestBed.inject(HttpClient);
    ctrl = TestBed.inject(HttpTestingController);
  });

  afterEach(() => ctrl.verify());

  it('adds the bearer token to API requests', () => {
    http.get(`${base}/api/records`).subscribe();

    const req = ctrl.expectOne(`${base}/api/records`);
    expect(req.request.headers.get('Authorization')).toBe('Bearer abc');
    req.flush({});
  });

  it('does not send the token to other hosts', () => {
    http.get('https://example.org/x').subscribe();

    const req = ctrl.expectOne('https://example.org/x');
    expect(req.request.headers.has('Authorization')).toBe(false);
    req.flush({});
  });

  it('signs the user out and goes to /login on a 401', () => {
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    http.get(`${base}/api/records`).subscribe({ error: () => undefined });

    ctrl.expectOne(`${base}/api/records`).flush({ error: 'Authentication required' }, { status: 401, statusText: 'Unauthorized' });

    expect(TestBed.inject(AuthService).isLoggedIn()).toBe(false);
    expect(navigate).toHaveBeenCalledWith(['/login']);
  });
});
