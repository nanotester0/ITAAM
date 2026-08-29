import type { IncomingMessage, ServerResponse } from 'node:http';
import {
  ASSETS,
  AUDIT_LOGS,
  AUTO_HIDE_SECONDS,
  CREDENTIALS,
  DEMO_PERMISSIONS,
  DEMO_USER,
  GROUPS,
  LOCALES,
  ROLES,
  SESSION_ABSOLUTE_LIFETIME_SECONDS,
  SESSION_IDLE_TIMEOUT_SECONDS,
  SETTINGS,
  TRANSLATIONS,
  type MockAsset,
  type MockCredential,
} from './fixtures.ts';
import {
  isMutatingMethod,
  sendCsv,
  sendError,
  sendNoContent,
  sendNotImplemented,
  sendSuccess,
} from './http.ts';

export interface MockContext {
  readonly method: string;
  readonly segments: readonly string[];
  readonly url: URL;
  readonly request: IncomingMessage;
  readonly response: ServerResponse;
}

type Route = (ctx: MockContext) => boolean;

const ROUTES: readonly Route[] = [
  getHealth,
  getSettings,
  getSession,
  postLogin,
  postLogout,
  listUsers,
  getUser,
  listRoles,
  listGroups,
  listAuditLogs,
  exportAuditLogs,
  listLocales,
  listTranslations,
  listAssets,
  getAsset,
  listCredentials,
  revealCredential,
  listAssignments,
  rejectUnimplementedWrites,
];

export function dispatch(ctx: MockContext): boolean {
  return ROUTES.some((route) => route(ctx));
}

function getHealth(ctx: MockContext): boolean {
  if (!match(ctx, 'GET', 'system', 'health')) {
    return false;
  }

  sendSuccess(ctx.response, 200, {
    status: 'ok',
    checks: { database: 'ok', redis: 'ok', kms: 'ok' },
  });

  return true;
}

function getSettings(ctx: MockContext): boolean {
  if (!match(ctx, 'GET', 'system', 'settings')) {
    return false;
  }

  sendSuccess(ctx.response, 200, SETTINGS);

  return true;
}

function getSession(ctx: MockContext): boolean {
  if (!match(ctx, 'GET', 'auth', 'session')) {
    return false;
  }

  sendSuccess(ctx.response, 200, sessionPayload());

  return true;
}

function postLogin(ctx: MockContext): boolean {
  if (!match(ctx, 'POST', 'auth', 'login')) {
    return false;
  }

  sendSuccess(ctx.response, 200, sessionPayload());

  return true;
}

function postLogout(ctx: MockContext): boolean {
  if (!match(ctx, 'POST', 'auth', 'logout')) {
    return false;
  }

  sendNoContent(ctx.response);

  return true;
}

function listUsers(ctx: MockContext): boolean {
  if (!match(ctx, 'GET', 'users')) {
    return false;
  }

  sendSuccess(ctx.response, 200, [DEMO_USER]);

  return true;
}

function getUser(ctx: MockContext): boolean {
  if (!match(ctx, 'GET', 'users', '*')) {
    return false;
  }

  if (ctx.segments[1] !== DEMO_USER.id) {
    sendError(ctx.response, 404, 'identity.user_not_found', 'The requested user does not exist.');

    return true;
  }

  sendSuccess(ctx.response, 200, DEMO_USER);

  return true;
}

function listRoles(ctx: MockContext): boolean {
  if (!match(ctx, 'GET', 'roles')) {
    return false;
  }

  sendSuccess(ctx.response, 200, ROLES);

  return true;
}

function listGroups(ctx: MockContext): boolean {
  if (!match(ctx, 'GET', 'groups')) {
    return false;
  }

  sendSuccess(ctx.response, 200, GROUPS);

  return true;
}

function listAuditLogs(ctx: MockContext): boolean {
  if (!match(ctx, 'GET', 'audit-logs')) {
    return false;
  }

  sendSuccess(ctx.response, 200, AUDIT_LOGS);

  return true;
}

function exportAuditLogs(ctx: MockContext): boolean {
  if (!match(ctx, 'GET', 'audit-logs', 'export')) {
    return false;
  }

  sendCsv(
    ctx.response,
    'id,occurred_at,action,outcome,actor_username\n1,2026-08-29T08:12:00Z,LOGIN_SUCCESS,success,a.rahimi\n',
  );

  return true;
}

function listLocales(ctx: MockContext): boolean {
  if (!match(ctx, 'GET', 'i18n', 'locales')) {
    return false;
  }

  sendSuccess(ctx.response, 200, LOCALES);

  return true;
}

function listTranslations(ctx: MockContext): boolean {
  if (!match(ctx, 'GET', 'i18n', 'translations')) {
    return false;
  }

  sendSuccess(ctx.response, 200, TRANSLATIONS);

  return true;
}

function listAssets(ctx: MockContext): boolean {
  if (!match(ctx, 'GET', 'assets')) {
    return false;
  }

  const term = (ctx.url.searchParams.get('search') ?? '').toLowerCase();
  sendSuccess(
    ctx.response,
    200,
    ASSETS.filter((asset) => matchesSearch(asset, term)),
  );

  return true;
}

function getAsset(ctx: MockContext): boolean {
  if (!match(ctx, 'GET', 'assets', '*')) {
    return false;
  }

  const asset = ASSETS.find((entry) => entry.id === ctx.segments[1]);

  if (asset === undefined) {
    sendError(ctx.response, 404, 'asset.not_found', 'The requested asset does not exist.');

    return true;
  }

  sendSuccess(ctx.response, 200, asset);

  return true;
}

function listCredentials(ctx: MockContext): boolean {
  if (!match(ctx, 'GET', 'assets', '*', 'credentials')) {
    return false;
  }

  const summaries = CREDENTIALS.filter((credential) => credential.asset_id === ctx.segments[1]).map(
    toSummary,
  );
  sendSuccess(ctx.response, 200, summaries);

  return true;
}

function listAssignments(ctx: MockContext): boolean {
  if (!match(ctx, 'GET', 'assets', '*', 'assignments')) {
    return false;
  }

  const asset = ASSETS.find((entry) => entry.id === ctx.segments[1]);

  if (asset === undefined) {
    sendError(ctx.response, 404, 'asset.not_found', 'The requested asset does not exist.');

    return true;
  }

  sendSuccess(ctx.response, 200, [
    {
      id: 'as100000-0000-7000-8000-000000000001',
      asset_id: asset.id,
      user_id: asset.is_assigned_to_viewer ? DEMO_USER.id : null,
      group_id: null,
      access_level: 'reveal_credential',
      expires_at: null,
    },
  ]);

  return true;
}

function revealCredential(ctx: MockContext): boolean {
  if (!match(ctx, 'GET', 'assets', '*', 'credentials', '*', 'reveal')) {
    return false;
  }

  if (ctx.request.headers['x-confirm-reveal'] === undefined) {
    sendError(ctx.response, 400, 'validation.failed', 'Explicit reveal confirmation is required.');

    return true;
  }

  return finishReveal(ctx);
}

function finishReveal(ctx: MockContext): boolean {
  const credential = CREDENTIALS.find(
    (entry) => entry.credential_id === ctx.segments[3] && entry.asset_id === ctx.segments[1],
  );

  if (credential === undefined) {
    sendError(
      ctx.response,
      404,
      'vault.credential_not_found',
      'The requested credential does not exist.',
    );

    return true;
  }

  return sendRevealed(ctx, credential);
}

function sendRevealed(ctx: MockContext, credential: MockCredential): boolean {
  const asset = ASSETS.find((entry) => entry.id === ctx.segments[1]);

  if (asset?.is_assigned_to_viewer === false) {
    sendError(
      ctx.response,
      403,
      'vault.reveal_forbidden',
      'You are not permitted to reveal this credential.',
    );

    return true;
  }

  ctx.response.setHeader(
    'Cache-Control',
    'no-store, no-cache, max-age=0, must-revalidate, private',
  );
  sendSuccess(ctx.response, 200, {
    ...toSummary(credential),
    asset_name: asset?.name ?? '',
    secret: credential.secret,
    revealed_at: new Date().toISOString(),
    auto_hide_seconds: AUTO_HIDE_SECONDS,
  });

  return true;
}

function rejectUnimplementedWrites(ctx: MockContext): boolean {
  if (!isMutatingMethod(ctx.method)) {
    return false;
  }

  sendNotImplemented(ctx.response);

  return true;
}

function match(ctx: MockContext, method: string, ...parts: ReadonlyArray<string>): boolean {
  if (ctx.method !== method || ctx.segments.length !== parts.length) {
    return false;
  }

  return parts.every((part, index) => part === '*' || ctx.segments[index] === part);
}

function matchesSearch(asset: MockAsset, term: string): boolean {
  if (term === '') {
    return true;
  }

  const haystack = [asset.name, asset.host_address ?? '', ...asset.tags].join(' ').toLowerCase();

  return haystack.includes(term);
}

function toSummary(credential: MockCredential): Omit<MockCredential, 'secret'> {
  const summary: Record<string, unknown> = { ...credential };
  delete summary.secret;

  return summary as Omit<MockCredential, 'secret'>;
}

function sessionPayload(): Record<string, unknown> {
  return {
    user: DEMO_USER,
    permissions: DEMO_PERMISSIONS,
    mfa_verified: true,
    idle_timeout_seconds: SESSION_IDLE_TIMEOUT_SECONDS,
    absolute_lifetime_seconds: SESSION_ABSOLUTE_LIFETIME_SECONDS,
  };
}
