/**
 * Origir IAM 接入示例 —— Node.js 18+ / Express
 *
 * 这是一个独立的子站示例，演示标准授权码 + PKCE（S256）流程：
 *   1. GET /          展示会话或“使用 Origir IAM 登录”
 *   2. GET /login     生成 state / nonce / PKCE，跳转 IAM 授权端点
 *   3. GET /callback  校验 state，后端换令牌，再读取 UserInfo
 *   4. POST /logout   清理本地会话
 *
 * 启动前先设置环境变量（PowerShell 示例）：
 *   $env:IAM_ISSUER = 'http://127.0.0.1:8000'
 *   $env:IAM_CLIENT_ID = 'app_xxxxxxxx'
 *   $env:IAM_CLIENT_SECRET = 'ics_xxxxxxxx'   # 公共客户端可留空
 *   $env:IAM_REDIRECT_URI = 'http://localhost:3000/callback'
 *   npm install
 *   npm start
 *
 * 注意：在 IAM 管理台创建应用时，把 http://localhost:3000/callback 填入“回调地址”，
 * 勾选 openid、profile、email、roles、permissions、offline_access 即可体验完整能力。
 */
import crypto from 'node:crypto';
import express from 'express';

const config = {
  issuer: (process.env.IAM_ISSUER || 'http://127.0.0.1:8000').replace(/\/+$/, ''),
  clientId: process.env.IAM_CLIENT_ID || '',
  clientSecret: process.env.IAM_CLIENT_SECRET || '',
  redirectUri: process.env.IAM_REDIRECT_URI || 'http://localhost:3000/callback',
  scopes: (process.env.IAM_SCOPES || 'openid profile email roles permissions offline_access').split(/\s+/).filter(Boolean),
  port: Number(process.env.PORT || 3000),
};

if (!config.clientId) {
  console.error('请先设置 IAM_CLIENT_ID（在 IAM 管理台 → 应用接入 中创建应用后获取）。');
  process.exit(1);
}

const app = express();
app.disable('x-powered-by');
app.use(express.urlencoded({ extended: false }));

// 演示用内存会话存储；生产环境请换成 Redis / 数据库等持久化方案。
const sessions = new Map();
const pending = new Map();

function base64url(input) {
  return Buffer.from(input).toString('base64url');
}

function randomToken(bytes = 32) {
  return crypto.randomBytes(bytes).toString('base64url');
}

function readCookie(req, name) {
  const header = req.headers.cookie || '';
  for (const part of header.split(';')) {
    const index = part.indexOf('=');
    if (index === -1) continue;
    if (part.slice(0, index).trim() === name) {
      return decodeURIComponent(part.slice(index + 1).trim());
    }
  }
  return '';
}

function getSession(req) {
  const sid = readCookie(req, 'iam_example_sid');
  return sid ? sessions.get(sid) || null : null;
}

let discoveryCache = null;
async function discovery() {
  if (!discoveryCache) {
    const res = await fetch(`${config.issuer}/.well-known/openid-configuration`);
    if (!res.ok) throw new Error(`读取 Discovery 失败：HTTP ${res.status}`);
    discoveryCache = await res.json();
  }
  return discoveryCache;
}

async function tokenRequest(params) {
  const body = new URLSearchParams({ ...params, client_id: config.clientId });
  if (config.clientSecret) body.set('client_secret', config.clientSecret);
  const res = await fetch((await discovery()).token_endpoint, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' },
    body,
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    const error = new Error(data.error_description || data.error || `令牌请求失败：HTTP ${res.status}`);
    error.oauthError = data.error || 'token_error';
    throw error;
  }
  return data;
}

function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, (ch) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  }[ch]));
}

function page(title, body) {
  return `<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${escapeHtml(title)} · Node 示例子站</title>
<style>
  :root { color-scheme: light; }
  * { box-sizing: border-box; }
  body { margin: 0; font-family: "Segoe UI", "PingFang SC", "Microsoft YaHei", sans-serif; background: #f4f4ef; color: #14161a; }
  .wrap { max-width: 760px; margin: 0 auto; padding: 48px 24px; }
  .card { background: #fff; border: 1px solid #d9d9d2; border-radius: 20px; padding: 28px; box-shadow: 0 18px 40px -30px rgba(20, 22, 26, .35); }
  .eyebrow { font: 600 12px/1 ui-monospace, Consolas, monospace; letter-spacing: .12em; text-transform: uppercase; color: #5b5f68; }
  h1 { margin: 14px 0 10px; font-size: 30px; letter-spacing: -.02em; }
  p { line-height: 1.7; color: #3d414a; }
  .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 46px; padding: 0 20px; border: 0; border-radius: 999px; background: #2b46f0; color: #fff; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
  .btn:hover { background: #1e34cc; }
  .btn.ghost { background: transparent; color: #14161a; border: 1px solid #c9c9c2; }
  .row { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-top: 18px; }
  .avatar { width: 64px; height: 64px; border-radius: 18px; background: linear-gradient(135deg, #2b46f0, #1ab6c9); color: #fff; display: grid; place-items: center; font-size: 26px; font-weight: 700; }
  .who { display: flex; gap: 16px; align-items: center; }
  .who h1 { margin: 0; font-size: 24px; }
  .muted { color: #6b6f79; font-size: 14px; }
  dl { display: grid; grid-template-columns: 140px 1fr; gap: 10px 16px; margin: 22px 0 0; }
  dt { color: #6b6f79; font-size: 13px; }
  dd { margin: 0; word-break: break-word; font-weight: 600; }
  pre { margin: 18px 0 0; padding: 16px; border-radius: 14px; background: #0d1220; color: #dbe6f2; font: 13px/1.65 ui-monospace, Consolas, monospace; overflow-x: auto; }
  .chip { display: inline-block; margin: 2px 4px 2px 0; padding: 3px 9px; border-radius: 999px; background: #eef0ff; color: #2b46f0; font: 600 12px ui-monospace, Consolas, monospace; }
  .flash { margin-bottom: 16px; padding: 12px 16px; border-radius: 12px; background: #fdecec; color: #a3261f; font-size: 14px; }
</style>
</head>
<body><div class="wrap">${body}</div></body>
</html>`;
}

app.get('/', (req, res) => {
  const session = getSession(req);
  if (!session) {
    res.send(page('未登录', `
      <div class="card">
        <span class="eyebrow">Node.js / Express 示例子站</span>
        <h1>欢迎来到子站示例</h1>
        <p>点击下方按钮跳转到 Origir IAM 完成统一登录。登录成功后，本示例会在服务端用授权码换取令牌，并调用 UserInfo 读取你的资料、角色与权限。</p>
        <div class="row">
          <a class="btn" href="/login">使用 Origir IAM 登录</a>
          <a class="btn ghost" href="${escapeHtml(config.issuer)}/docs" target="_blank" rel="noopener">查看接入文档</a>
        </div>
      </div>`));
    return;
  }
  const user = session.user || {};
  const name = user.name || user.preferred_username || '已登录用户';
  const roles = Array.isArray(user.roles) ? user.roles : [];
  const permissions = Array.isArray(user.permissions) ? user.permissions : [];
  res.send(page('已登录', `
    <div class="card">
      <span class="eyebrow">统一登录成功</span>
      <div class="who" style="margin-top:16px">
        <div class="avatar">${escapeHtml(String(name).slice(0, 1).toUpperCase())}</div>
        <div>
          <h1>${escapeHtml(name)}</h1>
          <div class="muted">${escapeHtml(user.email || '')}</div>
        </div>
      </div>
      <dl>
        <dt>sub</dt><dd>${escapeHtml(user.sub || '')}</dd>
        <dt>用户名</dt><dd>${escapeHtml(user.preferred_username || '')}</dd>
        <dt>邮箱已验证</dt><dd>${user.email_verified ? '是' : '否'}</dd>
        <dt>角色</dt><dd>${roles.length ? roles.map((r) => `<span class="chip">${escapeHtml(r)}</span>`).join('') : '<span class="muted">无</span>'}</dd>
        <dt>权限</dt><dd>${permissions.length ? permissions.map((p) => `<span class="chip">${escapeHtml(p)}</span>`).join('') : '<span class="muted">无</span>'}</dd>
        <dt>令牌 scope</dt><dd>${escapeHtml(session.scopes || '')}</dd>
        <dt>刷新令牌</dt><dd>${session.tokens.refresh_token ? '已获取（支持轮换）' : '未申请 offline_access'}</dd>
      </dl>
      <div class="row">
        <form method="post" action="/refresh" style="margin:0"><button class="btn ghost" type="submit">刷新用户信息</button></form>
        <a class="btn ghost" href="/login">重新授权</a>
        <form method="post" action="/logout" style="margin:0"><button class="btn" type="submit">退出本示例</button></form>
      </div>
      <pre>${escapeHtml(JSON.stringify(user, null, 2))}</pre>
    </div>`));
});

app.get('/login', async (req, res) => {
  try {
    const doc = await discovery();
    const state = randomToken(24);
    const nonce = randomToken(24);
    const verifier = randomToken(48);
    const challenge = crypto.createHash('sha256').update(verifier).digest('base64url');
    pending.set(state, { nonce, verifier, createdAt: Date.now() });
    // 清理超过 10 分钟的待完成请求
    for (const [key, value] of pending) {
      if (Date.now() - value.createdAt > 10 * 60 * 1000) pending.delete(key);
    }
    const url = new URL(doc.authorization_endpoint);
    url.search = new URLSearchParams({
      response_type: 'code',
      client_id: config.clientId,
      redirect_uri: config.redirectUri,
      scope: config.scopes.join(' '),
      state,
      nonce,
      code_challenge: challenge,
      code_challenge_method: 'S256',
    }).toString();
    res.redirect(302, url.toString());
  } catch (error) {
    res.status(502).send(page('无法发起登录', `<div class="card"><div class="flash">${escapeHtml(error.message)}</div><a class="btn" href="/">返回</a></div>`));
  }
});

app.get('/callback', async (req, res) => {
  const fail = (message) => res.status(400).send(page('登录失败', `<div class="card"><h1>登录未完成</h1><div class="flash" style="margin-top:16px">${escapeHtml(message)}</div><a class="btn" href="/">返回首页</a></div>`));
  if (req.query.error) return fail(req.query.error_description || req.query.error);
  const state = String(req.query.state || '');
  const saved = pending.get(state);
  pending.delete(state);
  if (!saved) return fail('state 校验失败或授权会话已过期，请重新发起登录。');
  if (Date.now() - saved.createdAt > 10 * 60 * 1000) return fail('授权会话已过期，请重新发起登录。');
  const code = String(req.query.code || '');
  if (!code) return fail('回调缺少授权码。');

  try {
    const tokens = await tokenRequest({
      grant_type: 'authorization_code',
      code,
      redirect_uri: config.redirectUri,
      code_verifier: saved.verifier,
    });
    const userinfoRes = await fetch((await discovery()).userinfo_endpoint, {
      headers: { Authorization: `Bearer ${tokens.access_token}`, Accept: 'application/json' },
    });
    const user = await userinfoRes.json();
    if (!userinfoRes.ok) throw new Error(user.error_description || user.error || '读取用户信息失败');

    const sid = randomToken(32);
    sessions.set(sid, { user, tokens, scopes: tokens.scope || '', createdAt: Date.now() });
    res.setHeader('Set-Cookie', `iam_example_sid=${encodeURIComponent(sid)}; Path=/; HttpOnly; SameSite=Lax; Max-Age=28800${config.redirectUri.startsWith('https://') ? '; Secure' : ''}`);
    res.redirect(302, '/');
  } catch (error) {
    return fail(error.message);
  }
});

app.post('/refresh', async (req, res) => {
  const sid = readCookie(req, 'iam_example_sid');
  const session = sid ? sessions.get(sid) : null;
  if (!session) return res.redirect(302, '/');
  try {
    let tokens = session.tokens;
    if (tokens.refresh_token) {
      tokens = await tokenRequest({ grant_type: 'refresh_token', refresh_token: tokens.refresh_token });
      session.tokens = tokens;
      session.scopes = tokens.scope || session.scopes;
    }
    const userinfoRes = await fetch((await discovery()).userinfo_endpoint, {
      headers: { Authorization: `Bearer ${tokens.access_token}`, Accept: 'application/json' },
    });
    const user = await userinfoRes.json();
    if (!userinfoRes.ok) throw new Error(user.error_description || user.error || '读取用户信息失败');
    session.user = user;
    res.redirect(302, '/');
  } catch (error) {
    sessions.delete(sid);
    res.clearCookie('iam_example_sid', { path: '/' });
    res.status(400).send(page('刷新失败', `<div class="card"><h1>会话已失效</h1><div class="flash" style="margin-top:16px">${escapeHtml(error.message)}</div><a class="btn" href="/login">重新登录</a></div>`));
  }
});

app.post('/logout', (req, res) => {
  const sid = readCookie(req, 'iam_example_sid');
  if (sid) sessions.delete(sid);
  res.clearCookie('iam_example_sid', { path: '/' });
  res.redirect(302, '/');
});

app.listen(config.port, () => {
  console.log(`Node 示例子站已启动：http://localhost:${config.port}`);
  console.log(`Issuer：${config.issuer} · Client ID：${config.clientId}`);
  console.log(`请确认 IAM 应用已登记回调地址：${config.redirectUri}`);
});
