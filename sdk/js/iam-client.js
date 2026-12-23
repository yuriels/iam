/*!
 * Origir IAM 浏览器端 SDK v1.0.0
 * 零依赖，基于 fetch + Web Crypto（授权码 + PKCE S256），适用于公共客户端。
 *
 * 用法：
 *   const iam = new IamClient({
 *     issuer: 'https://iam.example.com',
 *     clientId: 'app_xxx',
 *     redirectUri: 'https://sub.example.com/auth/callback',
 *     scopes: ['openid', 'profile', 'email', 'offline_access'],
 *   });
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    var api = factory();
    root.IamClient = api.IamClient;
    root.IamError = api.IamError;
  }
})(typeof globalThis !== 'undefined' ? globalThis : this, function () {
  'use strict';

  var VERSION = '1.0.0';

  class IamError extends Error {
    constructor(message, error, status) {
      super(message);
      this.name = 'IamError';
      this.error = error || 'iam_error';
      this.status = status || 0;
    }
  }

  function base64url(bytes) {
    var binary = '';
    var view = bytes instanceof Uint8Array ? bytes : new Uint8Array(bytes);
    for (var i = 0; i < view.length; i++) binary += String.fromCharCode(view[i]);
    return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/g, '');
  }

  function base64urlDecode(input) {
    var value = String(input).replace(/-/g, '+').replace(/_/g, '/');
    while (value.length % 4) value += '=';
    var binary = atob(value);
    var bytes = new Uint8Array(binary.length);
    for (var i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
    return bytes;
  }

  function randomString(byteLength) {
    var bytes = new Uint8Array(byteLength || 32);
    crypto.getRandomValues(bytes);
    return base64url(bytes);
  }

  function decodeJwtPayload(jwt) {
    try {
      var parts = String(jwt).split('.');
      if (parts.length !== 3) return null;
      return JSON.parse(new TextDecoder().decode(base64urlDecode(parts[1])));
    } catch (e) {
      return null;
    }
  }

  class IamClient {
    constructor(config) {
      if (!config || typeof config !== 'object') {
        throw new IamError('缺少 IAM 客户端配置。', 'invalid_config');
      }
      var issuer = String(config.issuer || '').replace(/\/+$/, '');
      if (!/^https?:\/\//i.test(issuer)) {
        throw new IamError('issuer 必须是有效的 http(s) 地址。', 'invalid_config');
      }
      this.issuer = issuer;
      this.clientId = String(config.clientId || '');
      this.clientSecret = String(config.clientSecret || '');
      this.redirectUri = String(config.redirectUri || '');
      this.scopes = Array.isArray(config.scopes) ? config.scopes.slice() : ['openid', 'profile', 'email'];
      this.endpoints = Object.assign({}, config.endpoints || {});
      this.fetchImpl = config.fetch || (typeof fetch !== 'undefined' ? fetch.bind(globalThis) : null);
      this._discovery = null;
      if (!this.fetchImpl) {
        throw new IamError('当前环境不支持 fetch。', 'invalid_config');
      }
    }

    static randomString(n) {
      return randomString(n);
    }

    static decodeJwtPayload(jwt) {
      return decodeJwtPayload(jwt);
    }

    generateState() {
      return randomString(24);
    }

    async generatePkce() {
      if (!globalThis.crypto || !globalThis.crypto.subtle) {
        throw new IamError('PKCE 需要安全上下文（HTTPS 或 localhost）与 Web Crypto 支持。', 'invalid_config');
      }
      var verifier = randomString(48);
      var digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(verifier));
      return {
        codeVerifier: verifier,
        codeChallenge: base64url(digest),
        codeChallengeMethod: 'S256',
      };
    }

    /**
     * 生成授权请求。返回 { url, state, nonce, codeVerifier, code_verifier, codeChallenge }。
     * 把 state 与 code_verifier 存入 sessionStorage，跳转 url 即可发起统一登录。
     */
    async createAuthorizationRequest(extra) {
      extra = Object.assign({}, extra || {});
      var state = extra.state || this.generateState();
      var nonce = extra.nonce || randomString(24);
      delete extra.state;
      delete extra.nonce;
      var pkce = await this.generatePkce();
      var params = Object.assign({
        response_type: 'code',
        client_id: this.clientId,
        redirect_uri: this.redirectUri,
        scope: this.scopes.join(' '),
        state: state,
        nonce: nonce,
        code_challenge: pkce.codeChallenge,
        code_challenge_method: 'S256',
      }, extra);
      var query = Object.keys(params)
        .filter(function (key) { return params[key] !== undefined && params[key] !== null && params[key] !== ''; })
        .map(function (key) { return encodeURIComponent(key) + '=' + encodeURIComponent(params[key]); })
        .join('&');
      return {
        url: (await this.endpoint('authorization_endpoint')) + '?' + query,
        state: state,
        nonce: nonce,
        codeVerifier: pkce.codeVerifier,
        code_verifier: pkce.codeVerifier,
        codeChallenge: pkce.codeChallenge,
        code_challenge: pkce.codeChallenge,
      };
    }

    verifyState(expected, actual) {
      return !!expected && !!actual && String(expected) === String(actual);
    }

    async exchangeCode(code, codeVerifier, extra) {
      if (!code) throw new IamError('缺少授权码 code。', 'invalid_request');
      var params = Object.assign({
        grant_type: 'authorization_code',
        code: code,
        redirect_uri: this.redirectUri,
      }, extra || {});
      if (codeVerifier) params.code_verifier = codeVerifier;
      return this._tokenRequest(params);
    }

    async refresh(refreshToken, scope) {
      if (!refreshToken) throw new IamError('缺少 refresh_token。', 'invalid_request');
      var params = { grant_type: 'refresh_token', refresh_token: refreshToken };
      if (scope) params.scope = Array.isArray(scope) ? scope.join(' ') : scope;
      return this._tokenRequest(params);
    }

    async clientCredentials(scope) {
      if (!this.clientSecret) throw new IamError('浏览器端不应持有客户端密钥，请改用后端 SDK。', 'invalid_config');
      var params = { grant_type: 'client_credentials' };
      if (scope) params.scope = Array.isArray(scope) ? scope.join(' ') : scope;
      return this._tokenRequest(params);
    }

    async userInfo(accessToken) {
      if (!accessToken) throw new IamError('缺少 access_token。', 'invalid_request');
      var res = await this._request('GET', await this.endpoint('userinfo_endpoint'), {
        headers: { Authorization: 'Bearer ' + accessToken, Accept: 'application/json' },
      });
      return this._decode(res);
    }

    async introspect(token, hint) {
      var params = { token: token };
      if (hint) params.token_type_hint = hint;
      var res = await this._postForm(await this.endpoint('introspection_endpoint'), params);
      return this._decode(res);
    }

    async revoke(token, hint) {
      if (!token) return;
      var params = { token: token };
      if (hint) params.token_type_hint = hint;
      var res = await this._postForm(await this.endpoint('revocation_endpoint'), params);
      if (!res.ok) await this._throw(res);
    }

    async logoutUrl(options) {
      options = typeof options === 'string' ? { postLogoutRedirectUri: options } : (options || {});
      var params = { client_id: this.clientId };
      if (options.postLogoutRedirectUri) params.post_logout_redirect_uri = options.postLogoutRedirectUri;
      if (options.state) params.state = options.state;
      if (options.idTokenHint) params.id_token_hint = options.idTokenHint;
      return (await this.endpoint('end_session_endpoint')) + '?' + new URLSearchParams(params).toString();
    }

    async discovery(force) {
      if (!this._discovery || force) {
        var res = await this._request('GET', this.issuer + '/.well-known/openid-configuration', {
          headers: { Accept: 'application/json' },
        });
        var data = await this._decode(res);
        var endpoints = {};
        [
          'authorization_endpoint', 'token_endpoint', 'userinfo_endpoint', 'jwks_uri',
          'revocation_endpoint', 'introspection_endpoint', 'end_session_endpoint',
        ].forEach(function (key) {
          if (data[key]) endpoints[key] = data[key];
        });
        this._discovery = endpoints;
      }
      return this._discovery;
    }

    async endpoint(name) {
      if (this.endpoints[name]) return this.endpoints[name];
      var discovered = await this.discovery();
      if (!discovered[name]) throw new IamError('无法解析端点：' + name, 'invalid_config');
      return discovered[name];
    }

    /**
     * 使用 JWKS 校验 RS256 ID Token 的签名与声明；成功返回 claims，失败抛出 IamError。
     */
    async verifyIdToken(idToken, expectedNonce) {
      var parts = String(idToken || '').split('.');
      if (parts.length !== 3) throw new IamError('ID Token 格式不正确。', 'invalid_token');
      var header = decodeJwtPayload(idToken) && JSON.parse(new TextDecoder().decode(base64urlDecode(parts[0])));
      var claims = decodeJwtPayload(idToken);
      if (!header || !claims) throw new IamError('ID Token 无法解析。', 'invalid_token');
      if (header.alg !== 'RS256') throw new IamError('仅支持 RS256 签名的 ID Token。', 'invalid_token');

      var jwksRes = await this._request('GET', await this.endpoint('jwks_uri'), { headers: { Accept: 'application/json' } });
      var jwks = await this._decode(jwksRes);
      var jwk = (jwks.keys || []).find(function (key) {
        return !header.kid || key.kid === header.kid;
      });
      if (!jwk || !jwk.n || !jwk.e) throw new IamError('找不到匹配的签名公钥。', 'invalid_token');

      var key = await crypto.subtle.importKey(
        'jwk',
        { kty: 'RSA', n: jwk.n, e: jwk.e, alg: 'RS256', ext: true },
        { name: 'RSASSA-PKCS1-v1_5', hash: 'SHA-256' },
        false,
        ['verify']
      );
      var valid = await crypto.subtle.verify(
        'RSASSA-PKCS1-v1_5',
        key,
        base64urlDecode(parts[2]),
        new TextEncoder().encode(parts[0] + '.' + parts[1])
      );
      if (!valid) throw new IamError('ID Token 签名校验失败。', 'invalid_token');

      var now = Math.floor(Date.now() / 1000);
      if (claims.iss !== this.issuer) throw new IamError('ID Token 的 iss 不匹配。', 'invalid_token');
      var aud = Array.isArray(claims.aud) ? claims.aud : [claims.aud];
      if (aud.indexOf(this.clientId) === -1) throw new IamError('ID Token 的 aud 不匹配。', 'invalid_token');
      if (claims.exp && Number(claims.exp) + 60 < now) throw new IamError('ID Token 已过期。', 'invalid_token');
      if (claims.nbf && Number(claims.nbf) - 60 > now) throw new IamError('ID Token 尚未生效。', 'invalid_token');
      if (expectedNonce && claims.nonce !== expectedNonce) throw new IamError('ID Token 的 nonce 校验失败。', 'invalid_token');
      return claims;
    }

    async _tokenRequest(params) {
      var res = await this._postForm(await this.endpoint('token_endpoint'), params);
      return this._decode(res);
    }

    async _postForm(url, params) {
      if (this.clientId) params.client_id = this.clientId;
      if (this.clientSecret) params.client_secret = this.clientSecret;
      var body = Object.keys(params)
        .filter(function (key) { return params[key] !== undefined && params[key] !== null; })
        .map(function (key) { return encodeURIComponent(key) + '=' + encodeURIComponent(params[key]); })
        .join('&');
      return this._request('POST', url, {
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' },
        body: body,
      });
    }

    _request(method, url, options) {
      var init = Object.assign({ method: method, credentials: 'omit', cache: 'no-store' }, options || {});
      init.headers = Object.assign({ 'X-Iam-Sdk': 'js/' + VERSION }, init.headers || {});
      return this.fetchImpl(url, init).catch(function (err) {
        throw new IamError('请求 IAM 失败：' + (err && err.message ? err.message : '网络错误'), 'network_error');
      });
    }

    async _decode(res) {
      var text = await res.text();
      var data = null;
      try { data = text ? JSON.parse(text) : null; } catch (e) { data = null; }
      if (!res.ok) {
        var message = (data && data.error_description) || (data && data.error) || ('IAM 请求失败（HTTP ' + res.status + '）');
        throw new IamError(message, data && data.error, res.status);
      }
      if (!data) throw new IamError('IAM 返回了无法解析的响应。', 'invalid_response', res.status);
      return data;
    }

    async _throw(res) {
      await this._decode(res);
    }
  }

  return { IamClient: IamClient, IamError: IamError };
});
