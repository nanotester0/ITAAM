import type { ServerResponse } from 'node:http';

export function sendSuccess(response: ServerResponse, status: number, data: unknown): void {
  response.statusCode = status;
  response.setHeader('Content-Type', 'application/json');
  response.end(JSON.stringify({ data, meta: { request_id: crypto.randomUUID() } }));
}

export function sendError(
  response: ServerResponse,
  status: number,
  code: string,
  detail: string,
): void {
  response.statusCode = status;
  response.setHeader('Content-Type', 'application/json');
  response.end(
    JSON.stringify({
      errors: [{ code, title: 'Request failed', detail }],
      meta: { request_id: crypto.randomUUID() },
    }),
  );
}

export function sendNoContent(response: ServerResponse): void {
  response.statusCode = 204;
  response.end();
}

export function sendNotImplemented(response: ServerResponse): void {
  sendError(
    response,
    501,
    'system.not_implemented',
    'This operation is in the OpenAPI contract but is not implemented on the development mock.',
  );
}

export function sendCsv(response: ServerResponse, body: string): void {
  response.statusCode = 200;
  response.setHeader('Content-Type', 'text/csv; charset=utf-8');
  response.setHeader('Content-Disposition', 'attachment; filename="audit-logs.csv"');
  response.end(body);
}

export function isMutatingMethod(method: string): boolean {
  return method === 'POST' || method === 'PATCH' || method === 'PUT' || method === 'DELETE';
}
