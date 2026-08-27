import type { Connect, Plugin } from 'vite';
import type { ServerResponse } from 'node:http';

/**
 * Dev-only mock of the ITAAM API.
 *
 * Implemented as Vite server middleware rather than an in-browser mock library for two reasons:
 * no mocking code can ever reach the production bundle, and the SPA keeps calling relative
 * `/api/v1/...` URLs exactly as it will in production behind a reverse proxy.
 *
 * It reproduces the real contract faithfully — the envelope shape, the error codes, the
 * `X-Confirm-Reveal` requirement, the no-store headers, and the RBAC denial for unassigned
 * assets — so the UI is exercising real behaviour, not a happy path.
 */

const API_PREFIX = '/api/v1';

const ARTIFICIAL_LATENCY_MS = 260;

const AUTO_HIDE_SECONDS = 30;

interface MockAsset {
  readonly id: string;
  readonly name: string;
  readonly asset_type: 'network_device' | 'server' | 'cloud_account' | 'application';
  readonly environment: 'production' | 'staging' | 'development';
  readonly host_address: string | null;
  readonly tags: readonly string[];
  readonly credential_count: number;
  readonly is_assigned_to_viewer: boolean;
}

interface MockCredential {
  readonly credential_id: string;
  readonly asset_id: string;
  readonly label: string;
  readonly credential_type: 'password' | 'api_key' | 'ssh_private_key' | 'certificate';
  readonly username_hint: string | null;
  readonly is_single_line: boolean;
  readonly rotated_at: string | null;
  readonly expires_at: string | null;
  readonly secret: string;
}

const ASSETS: readonly MockAsset[] = [
  {
    id: 'a1000000-0000-7000-8000-000000000001',
    name: 'core-sw-01 · Distribution Switch',
    asset_type: 'network_device',
    environment: 'production',
    host_address: '10.20.0.2',
    tags: ['network', 'datacentre-a'],
    credential_count: 2,
    is_assigned_to_viewer: true,
  },
  {
    id: 'a1000000-0000-7000-8000-000000000002',
    name: 'edge-fw-01 · Perimeter Firewall',
    asset_type: 'network_device',
    environment: 'production',
    host_address: '10.20.0.1',
    tags: ['network', 'security'],
    credential_count: 1,
    is_assigned_to_viewer: false,
  },
  {
    id: 'a1000000-0000-7000-8000-000000000003',
    name: 'app-db-primary · PostgreSQL 16',
    asset_type: 'server',
    environment: 'production',
    host_address: '10.40.12.8',
    tags: ['database', 'tier-1'],
    credential_count: 2,
    is_assigned_to_viewer: true,
  },
  {
    id: 'a1000000-0000-7000-8000-000000000004',
    name: 'aws-prod · Root Billing Console',
    asset_type: 'cloud_account',
    environment: 'production',
    host_address: null,
    tags: ['cloud', 'restricted'],
    credential_count: 1,
    is_assigned_to_viewer: false,
  },
  {
    id: 'a1000000-0000-7000-8000-000000000005',
    name: 'grafana-stage · Observability',
    asset_type: 'application',
    environment: 'staging',
    host_address: '10.60.4.20',
    tags: ['monitoring'],
    credential_count: 1,
    is_assigned_to_viewer: true,
  },
];

const CREDENTIALS: readonly MockCredential[] = [
  {
    credential_id: 'c1000000-0000-7000-8000-000000000001',
    asset_id: 'a1000000-0000-7000-8000-000000000001',
    label: 'Console — enable secret',
    credential_type: 'password',
    username_hint: 'netadmin',
    is_single_line: true,
    rotated_at: '2026-05-14T09:12:00Z',
    expires_at: null,
    secret: 'Tr0ub4dor&3-Core-Switch',
  },
  {
    credential_id: 'c1000000-0000-7000-8000-000000000002',
    asset_id: 'a1000000-0000-7000-8000-000000000001',
    label: 'SNMPv3 auth key',
    credential_type: 'api_key',
    username_hint: 'snmp-monitor',
    is_single_line: true,
    rotated_at: null,
    expires_at: null,
    secret: 'k7Qx-9fLp-2WvE-8sNz-4mHc',
  },
  {
    credential_id: 'c1000000-0000-7000-8000-000000000003',
    asset_id: 'a1000000-0000-7000-8000-000000000002',
    label: 'Admin console',
    credential_type: 'password',
    username_hint: 'fwadmin',
    is_single_line: true,
    rotated_at: '2026-07-02T16:40:00Z',
    expires_at: null,
    secret: 'Perimeter!Guard-2026',
  },
  {
    credential_id: 'c1000000-0000-7000-8000-000000000004',
    asset_id: 'a1000000-0000-7000-8000-000000000003',
    label: 'postgres superuser',
    credential_type: 'password',
    username_hint: 'postgres',
    is_single_line: true,
    rotated_at: '2026-08-01T11:05:00Z',
    expires_at: null,
    secret: 'pg-S7r0ng-Pa55w0rd-primary',
  },
  {
    credential_id: 'c1000000-0000-7000-8000-000000000005',
    asset_id: 'a1000000-0000-7000-8000-000000000003',
    label: 'Backup agent SSH key',
    credential_type: 'ssh_private_key',
    username_hint: 'backup-agent',
    is_single_line: false,
    rotated_at: '2026-03-19T08:00:00Z',
    expires_at: '2027-03-19T08:00:00Z',
    secret:
      '-----BEGIN OPENSSH PRIVATE KEY-----\nb3BlbnNzaC1rZXktdjEAAAAABG5vbmUAAAAEbm9uZQAAAAAAAAABAAABlwAAAAdzc2gtcn\nNhAAAAAwEAAQAAAYEAwQ3mR2xK9pLbN4vZ8tHcY6sJ1fXeD5aQwUvB0nMkT7iOgP2yRlZc\n(truncated demonstration material — not a real key)\n-----END OPENSSH PRIVATE KEY-----',
  },
  {
    credential_id: 'c1000000-0000-7000-8000-000000000006',
    asset_id: 'a1000000-0000-7000-8000-000000000004',
    label: 'Root account password',
    credential_type: 'password',
    username_hint: 'aws-root@example.org',
    is_single_line: true,
    rotated_at: '2026-01-08T13:22:00Z',
    expires_at: null,
    secret: 'r00t-Ac[ount-Br3ak-Gl4ss',
  },
  {
    credential_id: 'c1000000-0000-7000-8000-000000000007',
    asset_id: 'a1000000-0000-7000-8000-000000000005',
    label: 'Admin API token',
    credential_type: 'api_key',
    username_hint: 'svc-grafana',
    is_single_line: true,
    rotated_at: '2026-06-30T07:45:00Z',
    expires_at: null,
    secret: 'glsa_9QmXk2LpZ7vRt4Nc8BwE1sYhJd3Ff6Ga',
  },
];

export function apiMockPlugin(): Plugin {
  return {
    name: 'itaam-api-mock',
    apply: 'serve',
    configureServer(server) {
      server.middlewares.use(API_PREFIX, handleRequest);
    },
  };
}

const handleRequest: Connect.NextHandleFunction = (request, response, next) => {
  const url = new URL(request.url ?? '/', 'http://localhost');
  const segments = url.pathname.split('/').filter(Boolean);

  setTimeout(() => {
    route(segments, url, request, response, next);
  }, ARTIFICIAL_LATENCY_MS);
};

function route(
  segments: readonly string[],
  url: URL,
  request: Connect.IncomingMessage,
  response: ServerResponse,
  next: Connect.NextFunction,
): void {
  // GET /assets
  if (segments.length === 1 && segments[0] === 'assets') {
    const term = (url.searchParams.get('search') ?? '').toLowerCase();
    const matches = ASSETS.filter((asset) => matchesSearch(asset, term));

    sendSuccess(response, 200, matches);

    return;
  }

  // GET /assets/{id}/credentials
  if (segments.length === 3 && segments[0] === 'assets' && segments[2] === 'credentials') {
    const summaries = CREDENTIALS.filter((credential) => credential.asset_id === segments[1]).map(
      toSummary,
    );

    sendSuccess(response, 200, summaries);

    return;
  }

  // GET /assets/{id}/credentials/{id}/reveal
  if (segments.length === 5 && segments[4] === 'reveal') {
    revealCredential(segments[1] as string, segments[3] as string, request, response);

    return;
  }

  next();
}

function revealCredential(
  assetId: string,
  credentialId: string,
  request: Connect.IncomingMessage,
  response: ServerResponse,
): void {
  if (request.headers['x-confirm-reveal'] === undefined) {
    sendError(response, 400, 'validation.failed', 'Explicit reveal confirmation is required.');

    return;
  }

  const credential = CREDENTIALS.find(
    (entry) => entry.credential_id === credentialId && entry.asset_id === assetId,
  );

  if (credential === undefined) {
    sendError(
      response,
      404,
      'vault.credential_not_found',
      'The requested credential does not exist.',
    );

    return;
  }

  const asset = ASSETS.find((entry) => entry.id === assetId);

  // Mirrors CredentialPolicy: a Password User may only reveal assets assigned to them. The real
  // API resolves this from `asset_assignments`; here the fixture flag stands in for that.
  if (asset?.is_assigned_to_viewer === false) {
    sendError(
      response,
      403,
      'vault.reveal_forbidden',
      'You are not permitted to reveal this credential.',
    );

    return;
  }

  response.setHeader('Cache-Control', 'no-store, no-cache, max-age=0, must-revalidate, private');
  sendSuccess(response, 200, {
    ...toSummary(credential),
    asset_name: asset?.name ?? '',
    secret: credential.secret,
    revealed_at: new Date().toISOString(),
    auto_hide_seconds: AUTO_HIDE_SECONDS,
  });
}

function matchesSearch(asset: MockAsset, term: string): boolean {
  if (term === '') {
    return true;
  }

  const haystack = [asset.name, asset.host_address ?? '', ...asset.tags].join(' ').toLowerCase();

  return haystack.includes(term);
}

/** Strips the secret, mirroring the backend's separate CredentialSummaryResource. */
function toSummary(credential: MockCredential): Omit<MockCredential, 'secret'> {
  const summary: Record<string, unknown> = { ...credential };
  delete summary.secret;

  return summary as Omit<MockCredential, 'secret'>;
}

function sendSuccess(response: ServerResponse, status: number, data: unknown): void {
  response.statusCode = status;
  response.setHeader('Content-Type', 'application/json');
  response.end(JSON.stringify({ data, meta: { request_id: crypto.randomUUID() } }));
}

function sendError(response: ServerResponse, status: number, code: string, detail: string): void {
  response.statusCode = status;
  response.setHeader('Content-Type', 'application/json');
  response.end(
    JSON.stringify({
      errors: [{ code, title: 'Request failed', detail }],
      meta: { request_id: crypto.randomUUID() },
    }),
  );
}
