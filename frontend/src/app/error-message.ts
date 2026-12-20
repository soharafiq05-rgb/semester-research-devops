import { HttpErrorResponse } from '@angular/common/http';

/** Turn an API error into a short message a user can act on. */
export function describeError(error: unknown): string {
  if (error instanceof HttpErrorResponse) {
    if (error.status === 0) {
      return 'Cannot reach the server. Check that the backend is running and CORS allows this address.';
    }
    const body = error.error as { error?: string; fields?: Record<string, string> } | null;
    if (body?.fields) {
      return Object.values(body.fields).join(' ');
    }
    if (body?.error) {
      return body.error;
    }
    return `Request failed (HTTP ${error.status}).`;
  }
  return 'Something went wrong.';
}
