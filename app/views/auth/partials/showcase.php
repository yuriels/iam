<section class="entry-showcase">
    <div class="entry-showcase-top">
        <span class="entry-brand"><?= brand_html('brand brand-dark', true) ?></span>
        <span class="entry-live"><i></i> 统一身份中心 · 运行中</span>
    </div>

    <div class="entry-hero">
        <p class="entry-kicker"><i></i> IDENTITY PROVIDER</p>
        <h1>账号登录<br>注册与<br><span class="entry-hl">应用授权</span></h1>
        <p class="entry-lead">在身份中心完成账号登录、注册与应用授权。子站通过 OAuth 2.0 / OpenID Connect 接入。</p>
    </div>

    <div class="entry-work" aria-hidden="true">
        <div class="work-tile work-tile-main">
            <div class="work-tile-head"><span>授权请求</span><span>GET /oauth/authorize</span></div>
            <div class="work-art">
                <svg viewBox="0 0 420 240" preserveAspectRatio="xMidYMid meet">
                    <rect x="36" y="42" width="250" height="150" fill="#171A42" stroke="rgba(242,243,247,.28)" stroke-width="1"/>
                    <rect x="58" y="62" width="250" height="150" fill="#5948F6"/>
                    <rect x="80" y="82" width="250" height="136" fill="#1AB6C9"/>
                    <rect x="80" y="82" width="250" height="136" fill="none" stroke="#0D0F2C" stroke-opacity=".35" stroke-width="1"/>
                    <circle cx="112" cy="118" r="17" fill="#F2F3F7"/>
                    <path d="M112 108a7 7 0 1 1 0 14 7 7 0 0 1 0-14Zm-11 25c2.5-5.5 6.5-8 11-8s8.5 2.5 11 8" fill="none" stroke="#0D0F2C" stroke-width="3.2" stroke-linecap="round"/>
                    <g fill="rgba(13,15,44,.72)">
                        <rect x="142" y="108" width="92" height="7" rx="3.5"/>
                        <rect x="142" y="124" width="62" height="6" rx="3"/>
                        <rect x="142" y="138" width="78" height="6" rx="3"/>
                    </g>
                    <g transform="translate(104 168)">
                        <circle cx="18" cy="0" r="14" fill="#FF6B3D"/>
                        <circle cx="62" cy="0" r="14" fill="#0D0F2C"/>
                        <circle cx="106" cy="0" r="14" fill="#F2F3F7"/>
                        <path d="M32 0h16M76 0h16" stroke="#0D0F2C" stroke-width="2.5" stroke-dasharray="4 4"/>
                    </g>
                    <g stroke="rgba(242,243,247,.2)" stroke-width="1">
                        <path d="M58 100h22"/><path d="M58 156h22"/><path d="M58 188h22"/>
                    </g>
                    <circle cx="352" cy="58" r="26" fill="#FFB21A"/>
                    <path d="M342 58l7 7 13-14" fill="none" stroke="#0D0F2C" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </div>
            <div class="work-tile-foot"><strong>授权码 + PKCE</strong><span>换取访问令牌</span></div>
        </div>
        <div class="work-tile work-tile-paper">
            <div class="work-tile-head"><span>角色权限</span><span>RBAC</span></div>
            <div class="work-art-typo"><span>权</span><i></i></div>
            <div class="work-tile-foot"><strong>角色关联权限，按授权范围返回</strong></div>
        </div>
        <div class="work-tile work-tile-violet">
            <div class="work-tile-head"><span>子站接入</span><span>OIDC Discovery</span></div>
            <div class="work-code">
                <code>POST /oauth/token</code>
                <span class="work-dot"></span>
                <span class="work-dot work-dot-cyan"></span>
            </div>
            <div class="work-tile-foot"><strong>登记应用信息与回调地址</strong></div>
        </div>
    </div>

    <div class="entry-showcase-foot">
        <span>PHP 8 · SQLite · OAuth 2.0 · OIDC</span>
        <span>Origir IAM <?= e(IAM_VERSION) ?></span>
    </div>
</section>
