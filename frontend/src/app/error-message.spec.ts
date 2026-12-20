import { HttpErrorResponse } from '@angular/common/http';
import { describeError } from './error-message';

describe('describeError', () => {
  it('explains network failures', () => {
    expect(describeError(new HttpErrorResponse({ status: 0 }))).toContain('Cannot reach the server');
  });

  it('prefers the API error message', () => {
    expect(describeError(new HttpErrorResponse({ status: 401, error: { error: 'Invalid email or password' } }))).toBe(
      'Invalid email or password',
    );
  });

  it('joins field validation messages', () => {
    const e = new HttpErrorResponse({ status: 422, error: { fields: { email: 'A valid email is required' } } });
    expect(describeError(e)).toBe('A valid email is required');
  });

  it('falls back to the status code', () => {
    expect(describeError(new HttpErrorResponse({ status: 500 }))).toBe('Request failed (HTTP 500).');
  });
});
