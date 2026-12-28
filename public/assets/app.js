(function () {
    'use strict';

    var root = document.documentElement;
    var UI = window.IamUI = window.IamUI || {};
    var themePreviewColor = null;

    function iconMarkup(name) {
        return '<svg class="icon" aria-hidden="true"><use href="#i-' + name + '"></use></svg>';
    }

    function clampChannel(value) {
        return Math.max(0, Math.min(255, Math.round(value)));
    }

    function rgbToHex(r, g, b) {
        return '#' + [r, g, b].map(function (value) {
            return clampChannel(value).toString(16).padStart(2, '0');
        }).join('');
    }

    function hexToRgb(hex) {
        var value = String(hex || '').replace('#', '');
        return [
            parseInt(value.slice(0, 2), 16) || 0,
            parseInt(value.slice(2, 4), 16) || 0,
            parseInt(value.slice(4, 6), 16) || 0
        ];
    }

    function mixHex(hex, target, weight) {
        var a = hexToRgb(hex);
        var b = hexToRgb(target);
        return rgbToHex(
            a[0] + (b[0] - a[0]) * weight,
            a[1] + (b[1] - a[1]) * weight,
            a[2] + (b[2] - a[2]) * weight
        );
    }

    function hexLuminance(hex) {
        var rgb = hexToRgb(hex);
        var channel = function (value) {
            var s = value / 255;
            return s <= 0.03928 ? s / 12.92 : Math.pow((s + 0.055) / 1.055, 2.4);
        };
        return 0.2126 * channel(rgb[0]) + 0.7152 * channel(rgb[1]) + 0.0722 * channel(rgb[2]);
    }

    function buildThemePalette(hex, dark) {
        var base = hexToRgb(hex);
        var accent = hex;
        var hover;
        var ink;
        var bright;
        var guard = 0;
        if (dark) {
            accent = mixHex(hex, '#ffffff', 0.08);
            while (hexLuminance(accent) > 0.28 && guard < 24) {
                accent = mixHex(accent, '#000000', 0.12);
                guard += 1;
            }
            hover = mixHex(accent, '#ffffff', 0.14);
            ink = mixHex(hex, '#ffffff', 0.44);
            guard = 0;
            while (hexLuminance(ink) < 0.46 && guard < 24) {
                ink = mixHex(ink, '#ffffff', 0.12);
                guard += 1;
            }
            bright = mixHex(hex, '#ffffff', 0.5);
        } else {
            while (hexLuminance(accent) > 0.34 && guard < 24) {
                accent = mixHex(accent, '#000000', 0.12);
                guard += 1;
            }
            hover = mixHex(accent, '#000000', 0.16);
            ink = mixHex(hex, '#000000', 0.14);
            guard = 0;
            while (hexLuminance(ink) > 0.22 && guard < 24) {
                ink = mixHex(ink, '#000000', 0.12);
                guard += 1;
            }
            bright = mixHex(hex, '#ffffff', 0.36);
        }
        var rgb = base[0] + ', ' + base[1] + ', ' + base[2];
        return {
            accent: accent,
            hover: hover,
            ink: ink,
            bright: bright,
            soft: 'rgba(' + rgb + ', ' + (dark ? 0.18 : 0.12) + ')',
            focus: '0 0 0 3px rgba(' + rgb + ', ' + (dark ? 0.44 : 0.28) + ')',
            rgb: rgb,
            bgGrad: dark
                ? 'radial-gradient(1100px 560px at 86% -8%, rgba(' + rgb + ', 0.18), transparent 62%), radial-gradient(820px 480px at -8% 102%, rgba(255, 178, 26, 0.07), transparent 58%)'
                : 'radial-gradient(1100px 560px at 86% -8%, rgba(' + rgb + ', 0.12), transparent 62%), radial-gradient(820px 480px at -8% 102%, rgba(255, 178, 26, 0.11), transparent 58%)'
        };
    }

    function applyThemePalette(hex) {
        if (!/^#[0-9a-f]{6}$/.test(hex)) {
            return;
        }
        var palette = buildThemePalette(hex, root.dataset.theme === 'dark');
        root.style.setProperty('--accent', palette.accent);
        root.style.setProperty('--accent-hover', palette.hover);
        root.style.setProperty('--accent-ink', palette.ink);
        root.style.setProperty('--accent-bright', palette.bright);
        root.style.setProperty('--accent-soft', palette.soft);
        root.style.setProperty('--accent-rgb', palette.rgb);
        root.style.setProperty('--focus', palette.focus);
        root.style.setProperty('--bg-grad', palette.bgGrad);
    }

    function refreshThemePreview() {
        if (themePreviewColor) {
            applyThemePalette(themePreviewColor);
        }
    }

    function setTheme(theme, persist) {
        root.dataset.theme = theme === 'dark' ? 'dark' : 'light';
        refreshThemePreview();
        if (persist) {
            try {
                localStorage.setItem('iam-theme', root.dataset.theme);
            } catch (err) {
                /* 忽略隐私模式下的存储错误 */
            }
        }
        document.querySelectorAll('[data-theme-toggle]').forEach(function (button) {
            button.setAttribute('aria-label', root.dataset.theme === 'dark' ? '切换到浅色模式' : '切换到深色模式');
            button.setAttribute('title', root.dataset.theme === 'dark' ? '切换到浅色模式' : '切换到深色模式');
        });
    }

    setTheme(root.dataset.theme || 'light', false);

    UI.toast = function (message, type) {
        var stack = document.getElementById('toast-stack');
        if (!stack) {
            return;
        }
        var tone = type === 'error' ? 'error' : (type === 'info' ? 'info' : 'success');
        var toast = document.createElement('div');
        toast.className = 'toast toast-' + tone;
        toast.setAttribute('role', tone === 'error' ? 'alert' : 'status');
        toast.innerHTML = iconMarkup(tone === 'success' ? 'check' : (tone === 'error' ? 'alert' : 'info')) + '<span class="toast-text"></span>';
        toast.querySelector('.toast-text').textContent = String(message || '');
        while (stack.children.length >= 3) {
            stack.removeChild(stack.firstElementChild);
        }
        stack.appendChild(toast);
        window.setTimeout(function () {
            toast.classList.add('is-leaving');
            window.setTimeout(function () {
                if (toast.parentNode) {
                    toast.parentNode.removeChild(toast);
                }
            }, 220);
        }, 2800);
    };

    function legacyCopy(text) {
        var area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.top = '-1000px';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        var ok = false;
        try {
            ok = document.execCommand('copy');
        } catch (err) {
            ok = false;
        }
        document.body.removeChild(area);
        return ok;
    }

    UI.copy = function (text) {
        var value = String(text == null ? '' : text);
        if (!value) {
            return Promise.resolve(false);
        }
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(value).then(function () {
                return true;
            }).catch(function () {
                return legacyCopy(value);
            });
        }
        return Promise.resolve(legacyCopy(value));
    };

    document.addEventListener('click', function (event) {
        var target = event.target;
        if (!(target instanceof Element)) {
            return;
        }

        var themeButton = target.closest('[data-theme-toggle]');
        if (themeButton) {
            setTheme(root.dataset.theme === 'dark' ? 'light' : 'dark', true);
            return;
        }

        var dismiss = target.closest('[data-dismiss="flash"]');
        if (dismiss) {
            var flash = dismiss.closest('.flash');
            if (flash) {
                flash.remove();
            }
            return;
        }

        var passwordToggle = target.closest('[data-toggle-password]');
        if (passwordToggle) {
            var wrap = passwordToggle.closest('.input-wrap');
            var input = wrap ? wrap.querySelector('[data-password-input]') : null;
            if (input) {
                var showing = input.type === 'text';
                input.type = showing ? 'password' : 'text';
                passwordToggle.classList.toggle('is-visible', !showing);
                passwordToggle.setAttribute('aria-label', showing ? '显示密码' : '隐藏密码');
                passwordToggle.setAttribute('title', showing ? '显示密码' : '隐藏密码');
            }
            return;
        }

        var copyButton = target.closest('[data-copy-text]');
        if (copyButton) {
            var text = copyButton.getAttribute('data-copy-text') || '';
            var label = copyButton.getAttribute('data-copy-label') || '已复制到剪贴板';
            UI.copy(text).then(function (ok) {
                UI.toast(ok ? label : '复制失败，请手动选择后复制', ok ? 'success' : 'error');
            });
        }
    });

    document.addEventListener('change', function (event) {
        var target = event.target;
        if (!(target instanceof HTMLInputElement)) {
            return;
        }
        var pick = target.closest('.role-pick, .scope-pick, .perm-item');
        if (pick && target.type === 'checkbox') {
            pick.classList.toggle('is-checked', target.checked);
        }
        if (target.hasAttribute('data-access-mode')) {
            syncAccessPanels();
        }
    });

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }
        var trigger = event.submitter || form.querySelector('[data-confirm-submit]');
        if (trigger && trigger.hasAttribute('data-confirm-submit')) {
            var message = trigger.getAttribute('data-confirm-submit') || '确定继续吗？';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        }
    });

    // 应用配置：按“访问控制”模式显示对应的角色 / 用户选择区。
    function syncAccessPanels() {
        var selected = document.querySelector('[data-access-mode]:checked');
        var value = selected ? selected.value : 'all';
        document.querySelectorAll('[data-access-panel]').forEach(function (panel) {
            panel.hidden = panel.getAttribute('data-access-panel') !== value;
        });
    }
    if (document.querySelector('[data-access-mode]')) {
        syncAccessPanels();
    }

    // 账户中心：选择头像后即时预览（实际裁剪与保存由服务端完成）。
    var avatarInputs = document.querySelectorAll('[data-avatar-input]');
    if (avatarInputs.length) {
        var avatarPreviewUrl = null;
        avatarInputs.forEach(function (input) {
            input.addEventListener('change', function () {
                var file = input.files && input.files[0];
                if (!file) {
                    return;
                }
                var allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
                var maxMb = parseFloat(input.getAttribute('data-avatar-max-mb') || '5') || 5;
                if (allowed.indexOf(file.type) === -1) {
                    UI.toast('头像仅支持 JPG、PNG、WebP 或 GIF 图片', 'error');
                    input.value = '';
                    return;
                }
                if (file.size <= 0) {
                    UI.toast('头像文件为空，请重新选择', 'error');
                    input.value = '';
                    return;
                }
                if (file.size > maxMb * 1024 * 1024) {
                    UI.toast('头像图片不能超过 ' + maxMb + ' MB', 'error');
                    input.value = '';
                    return;
                }
                var preview = document.querySelector('[data-avatar-preview]');
                if (!preview) {
                    return;
                }
                if (avatarPreviewUrl && window.URL && URL.revokeObjectURL) {
                    URL.revokeObjectURL(avatarPreviewUrl);
                }
                avatarPreviewUrl = URL.createObjectURL(file);
                var img = document.createElement('img');
                img.src = avatarPreviewUrl;
                img.alt = '头像预览';
                preview.innerHTML = '';
                preview.appendChild(img);
                UI.toast('已选择图片，点击“保存头像”生效', 'info');
            });
        });
    }

    // 密码强度仪表：在注册、改密与管理员设置密码时即时反馈。
    function updatePasswordMeter(input) {
        var field = input.closest('.field');
        var meter = field ? field.querySelector('[data-password-meter]') : null;
        if (!meter) {
            return;
        }
        var value = input.value || '';
        if (!value) {
            meter.hidden = true;
            meter.removeAttribute('data-level');
            return;
        }
        meter.hidden = false;

        var min = parseInt(input.getAttribute('data-strength-source') || '8', 10) || 8;
        var username = input.getAttribute('data-strength-username') || '';
        var email = input.getAttribute('data-strength-email') || '';
        var form = input.form;
        if (form) {
            if (!username) {
                var userInput = form.querySelector('input[name="username"]');
                username = userInput ? (userInput.value || '') : '';
            }
            if (!email) {
                var emailInput = form.querySelector('input[name="email"]');
                email = emailInput ? (emailInput.value || '') : '';
            }
        }

        var hasLower = /[a-z]/.test(value);
        var hasUpper = /[A-Z]/.test(value);
        var hasDigit = /\d/.test(value);
        var hasSymbol = /[^A-Za-z0-9]/.test(value);
        var classes = [hasLower, hasUpper, hasDigit, hasSymbol].filter(Boolean).length;
        var lower = value.toLowerCase();
        var commonWords = ['password', '123456', '12345678', 'qwerty', 'abc123', '111111', '000000', 'admin', 'letmein', 'iloveyou', 'welcome', 'monkey', 'dragon', '888888', '666666', 'passw0rd', 'p@ssword'];
        var isCommon = commonWords.some(function (word) {
            return lower.indexOf(word) !== -1;
        });
        var hasSequence = /(0123|1234|2345|3456|4567|5678|6789|abcd|bcde|cdef|qwer|asdf|zxcv)/i.test(value);
        var repeated = /^(.)\1+$/.test(value);
        var emailLocal = email.indexOf('@') > 0 ? email.split('@')[0] : '';
        var containsName = (username.length >= 3 && lower.indexOf(username.toLowerCase()) !== -1)
            || (emailLocal.length >= 3 && lower.indexOf(emailLocal.toLowerCase()) !== -1);

        var score = 0;
        if (value.length >= min) {
            score++;
        }
        if (value.length >= 12) {
            score++;
        }
        if (classes >= 2) {
            score++;
        }
        if (classes >= 3) {
            score++;
        }
        if (classes === 4) {
            score++;
        }
        if (value.length < min) {
            score = Math.min(score, 1);
        }
        if (isCommon || containsName) {
            score = Math.min(score, 1);
        }
        if (hasSequence || repeated) {
            score = Math.min(score, 2);
        }

        var level = score >= 4 ? 3 : score === 3 ? 2 : score === 2 ? 1 : 0;
        var meta = [
            { key: 'danger', label: '弱', width: 25 },
            { key: 'warn', label: '一般', width: 50 },
            { key: 'accent', label: '良好', width: 75 },
            { key: 'ok', label: '强', width: 100 }
        ][level];

        var hint;
        if (value.length < min) {
            hint = '至少需要 ' + min + ' 位字符。';
        } else if (isCommon || containsName) {
            hint = '避免使用常见弱密码，也不要包含用户名或邮箱。';
        } else if (hasSequence || repeated) {
            hint = '避免使用重复字符或连续顺序的字符。';
        } else if (classes < 3) {
            hint = '建议混合使用大小写字母、数字和符号。';
        } else if (value.length < 12) {
            hint = '再增加一些长度会更安全。';
        } else {
            hint = '长度与字符组合都不错，继续保持。';
        }

        meter.setAttribute('data-level', meta.key);
        var label = meter.querySelector('[data-password-meter-label]');
        var bar = meter.querySelector('[data-password-meter-bar]');
        var hintNode = meter.querySelector('[data-password-meter-hint]');
        if (label) {
            label.textContent = meta.label;
        }
        if (bar) {
            bar.style.width = meta.width + '%';
        }
        if (hintNode) {
            hintNode.textContent = hint;
        }
    }

    var strengthInputs = document.querySelectorAll('[data-strength-source]');
    if (strengthInputs.length) {
        strengthInputs.forEach(function (input) {
            input.addEventListener('input', function () {
                updatePasswordMeter(input);
            });
            if (input.value) {
                updatePasswordMeter(input);
            }
        });
        document.addEventListener('input', function (event) {
            var target = event.target;
            if (!(target instanceof HTMLInputElement) || target.hasAttribute('data-strength-source')) {
                return;
            }
            if (target.name !== 'username' && target.name !== 'email') {
                return;
            }
            var form = target.form;
            if (!form) {
                return;
            }
            form.querySelectorAll('[data-strength-source]').forEach(function (input) {
                updatePasswordMeter(input);
            });
        });
    }

    // 设置页：主题色预设、自定义取色与实时预览。
    var themePicker = document.querySelector('[data-theme-picker]');
    if (themePicker) {
        var themeColorInput = themePicker.querySelector('[data-theme-color-input]');
        var themeHexInput = themePicker.querySelector('[data-theme-hex]');
        var syncThemeSwatches = function (hex) {
            themePicker.querySelectorAll('[data-theme-preset]').forEach(function (button) {
                var active = String(button.getAttribute('data-theme-preset') || '').toLowerCase() === hex;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-checked', active ? 'true' : 'false');
            });
        };
        var previewTheme = function (hex, updateHexInput) {
            var value = String(hex || '').trim().toLowerCase();
            if (!/^#[0-9a-f]{6}$/.test(value)) {
                return false;
            }
            themePreviewColor = value;
            if (themeColorInput) {
                themeColorInput.value = value;
            }
            if (updateHexInput && themeHexInput) {
                themeHexInput.value = value.toUpperCase();
            }
            syncThemeSwatches(value);
            applyThemePalette(value);
            return true;
        };

        themePicker.addEventListener('click', function (event) {
            var target = event.target instanceof Element ? event.target : null;
            if (!target) {
                return;
            }
            var preset = target.closest('[data-theme-preset]');
            if (preset) {
                previewTheme(preset.getAttribute('data-theme-preset') || '', true);
                return;
            }
            var reset = target.closest('[data-theme-reset]');
            if (reset) {
                previewTheme(reset.getAttribute('data-theme-reset') || '#2b46f0', true);
            }
        });

        if (themeColorInput) {
            themeColorInput.addEventListener('input', function () {
                previewTheme(themeColorInput.value, true);
            });
        }
        if (themeHexInput) {
            themeHexInput.addEventListener('input', function () {
                var value = themeHexInput.value.trim();
                if (/^#[0-9a-fA-F]{6}$/.test(value)) {
                    previewTheme(value, false);
                }
            });
            themeHexInput.addEventListener('blur', function () {
                var value = themeHexInput.value.trim();
                if (/^#[0-9a-fA-F]{6}$/.test(value)) {
                    themeHexInput.value = value.toUpperCase();
                } else {
                    themeHexInput.value = themeColorInput ? themeColorInput.value.toUpperCase() : '#2B46F0';
                }
            });
        }
    }

    // 设置页：后台内容区风格（经典原版 / 玻璃质感）即时预览。
    var surfaceInputs = document.querySelectorAll('[data-surface-input]');
    if (surfaceInputs.length) {
        surfaceInputs.forEach(function (input) {
            input.addEventListener('change', function () {
                if (!input.checked) {
                    return;
                }
                var mode = input.value === 'classic' ? 'classic' : 'glass';
                document.body.classList.remove('app-surface-classic', 'app-surface-glass');
                document.body.classList.add('app-surface-' + mode);
            });
        });
    }

    // 版本更新页：拖拽 ZIP 更新包到上传区域，选择后回填文件输入框。
    var updateInputs = document.querySelectorAll('[data-update-input]');
    if (updateInputs.length) {
        updateInputs.forEach(function (input) {
            var zone = input.closest('[data-update-dropzone]');
            var form = input.form;
            var title = form ? form.querySelector('[data-update-drop-title]') : null;
            var hint = form ? form.querySelector('[data-update-drop-file]') : null;
            var defaultTitle = title ? title.textContent : '';
            var defaultHint = hint ? hint.textContent : '';

            var resetDropzone = function () {
                if (zone) {
                    zone.classList.remove('has-file', 'is-dragover');
                }
                if (title) {
                    title.textContent = defaultTitle;
                }
                if (hint) {
                    hint.textContent = defaultHint;
                }
            };

            var showFile = function (file) {
                if (!file) {
                    resetDropzone();
                    return;
                }
                if (!/\.zip$/i.test(file.name || '')) {
                    UI.toast('仅支持 .zip 格式的更新包', 'error');
                    input.value = '';
                    resetDropzone();
                    return;
                }
                if (zone) {
                    zone.classList.add('has-file');
                }
                if (title) {
                    title.textContent = '已选择：' + file.name;
                }
                if (hint) {
                    var sizeMb = file.size / (1024 * 1024);
                    hint.textContent = (sizeMb >= 0.1 ? sizeMb.toFixed(2) : (file.size / 1024).toFixed(1) + ' KB')
                        + ' · 点击“开始上传并更新”应用';
                }
            };

            input.addEventListener('change', function () {
                showFile(input.files && input.files[0]);
            });

            if (zone && !input.disabled) {
                ['dragenter', 'dragover'].forEach(function (name) {
                    zone.addEventListener(name, function (event) {
                        event.preventDefault();
                        event.stopPropagation();
                        zone.classList.add('is-dragover');
                    });
                });
                ['dragleave', 'dragend'].forEach(function (name) {
                    zone.addEventListener(name, function (event) {
                        event.preventDefault();
                        event.stopPropagation();
                        zone.classList.remove('is-dragover');
                    });
                });
                zone.addEventListener('drop', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    zone.classList.remove('is-dragover');
                    var files = event.dataTransfer && event.dataTransfer.files;
                    if (!files || !files.length) {
                        return;
                    }
                    var file = files[0];
                    try {
                        var transfer = new DataTransfer();
                        transfer.items.add(file);
                        input.files = transfer.files;
                    } catch (err) {
                        try {
                            input.files = files;
                        } catch (err2) {
                            UI.toast('当前浏览器不支持拖拽上传，请点击选择文件', 'error');
                            return;
                        }
                    }
                    showFile(file);
                });
            }
        });
    }

    UI.iconMarkup = iconMarkup;
})();
