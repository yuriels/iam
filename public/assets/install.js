(function () {
    'use strict';

    var form = document.querySelector('[data-install-site-form]');
    if (!form) {
        return;
    }
    var cfg = window.IAM || {};
    var probeUrl = cfg.rewriteProbeUrl || '/__rewrite_check';
    var card = form.querySelector('[data-rewrite-card]');
    var title = form.querySelector('[data-rewrite-title]');
    var desc = form.querySelector('[data-rewrite-desc]');
    var prettyInput = form.querySelector('[data-pretty-input]');

    if (card) {
        card.classList.add('is-checking');
    }

    fetch(probeUrl, { method: 'GET', cache: 'no-store', credentials: 'same-origin', headers: { 'Accept': 'text/plain' } })
        .then(function (response) {
            if (!response.ok) {
                throw new Error('probe failed');
            }
            return response.text();
        })
        .then(function (text) {
            if (text.indexOf('iam-rewrite-ok') === -1) {
                throw new Error('unexpected probe response');
            }
            if (prettyInput) {
                prettyInput.value = '1';
            }
            if (card) {
                card.classList.remove('is-checking', 'is-warn');
                card.classList.add('is-good');
            }
            if (title) {
                title.textContent = '服务器支持 URL 重写，将使用简洁链接';
            }
            if (desc) {
                desc.textContent = '安装后会生成 https://你的域名/oauth/authorize、/oauth/token 这样的地址；OIDC Discovery 与 SDK 将自动使用这些端点。';
            }
        })
        .catch(function () {
            if (prettyInput) {
                prettyInput.value = '0';
            }
            if (card) {
                card.classList.remove('is-checking', 'is-good');
                card.classList.add('is-warn');
            }
            if (title) {
                title.textContent = '未检测到 URL 重写，将使用兼容链接';
            }
            if (desc) {
                desc.textContent = '所有页面与 OAuth 端点都会通过 index.php?r=… 访问，功能完全一致；OIDC Discovery 会返回实际可用的端点地址。之后配置好伪静态可在设置中调整。';
            }
        });
})();
