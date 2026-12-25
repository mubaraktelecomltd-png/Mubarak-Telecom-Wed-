@php
    $settings = \Illuminate\Support\Facades\Schema::hasTable('site_settings')
        ? \Illuminate\Support\Facades\DB::table('site_settings')->pluck('setting_value', 'setting_key')
        : collect();

    $siteName = trim((string) ($settings['site_name'] ?? config('app.name', 'Telecom Server Pro')));
    $rawLogo = trim((string) ($settings['site_logo'] ?? ''));
    $logoUrl = null;

    if ($rawLogo !== '') {
        if (\Illuminate\Support\Str::startsWith($rawLogo, ['http://', 'https://', 'data:image/'])) {
            $logoUrl = $rawLogo;
        } else {
            $clean = ltrim(preg_replace('#^(public/|storage/)#', '', ltrim($rawLogo, '/')), '/');
            foreach (array_unique([$clean, 'storage/' . $clean, 'branding-assets/' . basename($clean)]) as $candidate) {
                $file = public_path($candidate);
                if (is_file($file) && is_readable($file)) {
                    $logoUrl = asset($candidate) . '?v=' . filemtime($file);
                    break;
                }
            }
        }
    }

    $currentUser = $user
        ?? \Illuminate\Support\Facades\Auth::guard('web')->user()
        ?? (\Illuminate\Support\Facades\Schema::hasTable('users')
            ? \App\Models\User::find(session('pending_pin_user_id'))
            : null);

    $displayUser = trim((string) ($currentUser->username ?? session('quick_login_username', '')));
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex,nofollow">
    <title>Security verification · {{ $siteName }}</title>
    @if($logoUrl)<link rel="icon" href="{{ $logoUrl }}">@endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root {
            --primary: #1e3a8a;
            --primary-light: #2563eb;
            --primary-dark: #172554;
            --accent: #0891b2;
            --bg-1: #0f172a;
            --bg-2: #164e63;
            --bg-3: #1e3a8a;
            --card-bg: rgba(255, 255, 255, 0.98);
            --ink: #0f172a;
            --muted: #64748b;
            --line: #e2e8f0;
            --ring: rgba(37, 99, 235, 0.16);
        }
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; -webkit-tap-highlight-color: transparent; }
        html { -webkit-text-size-adjust: 100%; }
        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
            min-height: 100vh;
            min-height: 100dvh;
            display: grid;
            place-items: center;
            padding: 20px 16px;
            background:
                radial-gradient(circle at 12% 18%, rgba(8, 145, 178, 0.38) 0%, transparent 45%),
                radial-gradient(circle at 88% 82%, rgba(37, 99, 235, 0.34) 0%, transparent 48%),
                linear-gradient(145deg, var(--bg-1) 0%, var(--bg-2) 52%, var(--bg-3) 100%);
            color: var(--ink);
            -webkit-font-smoothing: antialiased;
        }
        .wrap { width: 100%; max-width: 400px; }
        .card {
            background: var(--card-bg);
            border-radius: 26px;
            padding: 30px 24px 24px;
            box-shadow: 0 25px 60px -12px rgba(2, 6, 23, 0.45), 0 8px 20px -6px rgba(2, 6, 23, 0.2);
            border: 1px solid rgba(255, 255, 255, 0.85);
            position: relative;
            overflow: hidden;
            animation: cardReveal .26s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .card::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--accent) 0%, var(--primary-light) 55%, var(--primary) 100%);
        }
        @keyframes cardReveal {
            from { opacity: 0; transform: translateY(12px) scale(0.985); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        .brand {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            margin-bottom: 16px;
            color: var(--primary-dark);
            font-size: 14px;
            font-weight: 800;
        }
        .logo {
            width: 30px; height: 30px;
            border-radius: 9px;
            object-fit: contain;
            background: #fff;
            border: 1px solid var(--line);
            padding: 2px;
        }
        .shield {
            width: 52px; height: 52px;
            margin: 0 auto 12px;
            display: grid; place-items: center;
            border-radius: 16px;
            background: linear-gradient(145deg, #eff6ff 0%, #dbeafe 100%);
            color: var(--primary-light);
            font-size: 22px;
            border: 1px solid #bfdbfe;
        }
        h1 { text-align: center; font-size: 21px; font-weight: 800; letter-spacing: -0.025em; color: var(--primary-dark); }
        .sub { margin: 6px 0 14px; text-align: center; color: var(--muted); font-size: 13px; line-height: 1.5; }
        .user {
            display: inline-flex; align-items: center; gap: 7px;
            margin: 0 auto 16px; padding: 6px 13px;
            border-radius: 999px;
            background: #f1f5f9; border: 1px solid var(--line);
            color: #334155; font-size: 12px; font-weight: 700;
        }
        .user-wrap { display: flex; justify-content: center; }
        .user i { color: var(--primary-light); }
        .alert {
            margin-bottom: 14px; padding: 10px 12px; border-radius: 12px;
            background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c;
            font-size: 12.5px; font-weight: 600; text-align: center;
        }
        label { display: block; margin-bottom: 7px; font-size: 12px; font-weight: 700; color: #475569; }
        .input-wrap { position: relative; margin-bottom: 14px; }
        input[type="password"], input[type="text"] {
            display: block; width: 100%; height: 52px;
            border: 1.5px solid #cbd5e1; border-radius: 13px;
            padding: 0 46px 0 16px; background: #f8fafc; color: var(--ink);
            font: 800 20px 'Plus Jakarta Sans', sans-serif; letter-spacing: 6px;
            outline: none; transition: all .18s ease;
        }
        input::placeholder { font: 500 14px 'Plus Jakarta Sans', sans-serif; letter-spacing: 0; color: #94a3b8; }
        input:focus { border-color: var(--primary-light); background: #fff; box-shadow: 0 0 0 4px var(--ring); }
        .eye {
            position: absolute; right: 8px; top: 50%; transform: translateY(-50%);
            width: 36px; height: 36px; border: 0; border-radius: 10px;
            background: transparent; color: #64748b; cursor: pointer;
        }
        .eye:hover { background: #e2e8f0; color: var(--ink); }
        button { font-family: inherit; }
        .primary, .bio {
            width: 100%; height: 48px; border-radius: 13px;
            font-size: 14px; font-weight: 700; cursor: pointer;
            display: inline-flex; align-items: center; justify-content: center; gap: 9px;
            transition: transform .14s ease, box-shadow .18s ease, border-color .18s ease, background .18s ease;
        }
        .primary {
            border: 0;
            background: linear-gradient(135deg, var(--primary-light) 0%, var(--primary) 100%);
            color: #fff;
            box-shadow: 0 12px 24px -8px rgba(37, 99, 235, 0.55);
        }
        .primary:active, .bio:active { transform: scale(0.985); }
        .primary:disabled, .bio:disabled { opacity: .68; cursor: wait; }
        .or {
            display: flex; align-items: center; gap: 10px;
            margin: 16px 0 14px; color: #94a3b8; font-size: 11px; font-weight: 700;
        }
        .or::before, .or::after { content: ""; height: 1px; flex: 1; background: var(--line); }
        .bio {
            border: 1.5px solid #cbd5e1;
            background: #f8fafc;
            color: var(--primary-dark);
        }
        .bio:hover { border-color: var(--primary-light); background: #eff6ff; color: var(--primary-light); }
        .bio i { font-size: 18px; color: var(--primary-light); }
        .bio-note {
            min-height: 18px; margin-top: 9px; text-align: center;
            color: var(--muted); font-size: 11.5px; line-height: 1.45;
        }
        .bio-note.ok { color: #15803d; font-weight: 600; }
        .bio-note.err { color: #b91c1c; font-weight: 600; }
        .links {
            display: flex; justify-content: center; flex-wrap: wrap; gap: 8px;
            margin-top: 16px; font-size: 12px;
        }
        .links a { color: var(--accent); text-decoration: none; font-weight: 700; }
        .links a:hover { text-decoration: underline; }
        .links .muted { color: #94a3b8; }
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation: none !important; transition: none !important; } }
    </style>
</head>
<body>
    <main class="wrap">
        <section class="card" aria-labelledby="pageTitle">
            <div class="brand">
                @if($logoUrl)<img class="logo" src="{{ $logoUrl }}" alt="" onerror="this.remove()">@endif
                <span>{{ $siteName }}</span>
            </div>

            <div class="shield"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></div>
            <h1 id="pageTitle">Security verification</h1>
            <p class="sub">Enter your 6-digit security PIN or use fingerprint to continue.</p>

            @if($displayUser !== '')
                <div class="user-wrap">
                    <div class="user"><i class="fa-solid fa-circle-user" aria-hidden="true"></i><span>{{ $displayUser }}</span></div>
                </div>
            @endif

            @if(session('error'))<div class="alert" role="alert">{{ session('error') }}</div>@endif
            @if($errors->any())<div class="alert" role="alert">{{ $errors->first() }}</div>@endif

            <form method="POST" action="{{ route('user.pin.verify.submit') }}" id="pinVerifyForm" autocomplete="off">
                @csrf
                <input type="hidden" name="device_id" id="mtDeviceIdInput" value="">
                <input type="hidden" name="auth_method" id="mtAuthMethodInput" value="pin">

                <label for="pinInputField">SECURITY PIN</label>
                <div class="input-wrap">
                    <input type="password" name="pin" id="pinInputField" placeholder="Enter 6-digit PIN"
                           inputmode="numeric" pattern="[0-9]*" maxlength="6" required autofocus
                           autocomplete="one-time-code" aria-label="Security PIN">
                    <button class="eye" type="button" id="togglePin" aria-label="Show PIN">
                        <i class="fa-regular fa-eye" id="eyeIcon" aria-hidden="true"></i>
                    </button>
                </div>
                <button type="submit" class="primary" id="verifySubmitBtn">
                    <span>Verify &amp; Continue</span>
                    <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                </button>
            </form>

            <div class="or">OR</div>
            <button type="button" class="bio" id="bioTriggerBtn">
                <i class="fa-solid fa-fingerprint" aria-hidden="true"></i>
                <span>Continue with Fingerprint</span>
            </button>
            <p class="bio-note" id="bioStatus" role="status" aria-live="polite">Tap fingerprint for instant verification.</p>

            <nav class="links" aria-label="Account help">
                <a href="{{ url('/contact') }}">Forgot PIN?</a>
                <span class="muted">·</span>
                <a href="{{ route('user.login') }}">Use another account</a>
            </nav>
        </section>
    </main>

    <script>
        (function () {
            const pin = document.getElementById('pinInputField');
            const form = document.getElementById('pinVerifyForm');
            const submit = document.getElementById('verifySubmitBtn');
            const eye = document.getElementById('togglePin');
            const eyeIcon = document.getElementById('eyeIcon');
            const bioButton = document.getElementById('bioTriggerBtn');
            const bioStatus = document.getElementById('bioStatus');
            const deviceInput = document.getElementById('mtDeviceIdInput');
            const authMethodInput = document.getElementById('mtAuthMethodInput');
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

            function getDeviceId() {
                let id = localStorage.getItem('mt_device_id');
                if (!id) {
                    id = 'dev_' + Math.random().toString(36).slice(2) + '_' + Date.now();
                    localStorage.setItem('mt_device_id', id);
                }
                return id;
            }

            function setBioNote(msg, type = '') {
                bioStatus.textContent = msg;
                bioStatus.className = 'bio-note' + (type ? ' ' + type : '');
            }

            function base64UrlToBuffer(base64url) {
                const pad = '='.repeat((4 - (base64url.length % 4)) % 4);
                const base64 = (base64url + pad).replace(/-/g, '+').replace(/_/g, '/');
                const raw = atob(base64);
                const buf = new Uint8Array(raw.length);
                for (let i = 0; i < raw.length; i++) buf[i] = raw.charCodeAt(i);
                return buf.buffer;
            }

            function bufferToBase64Url(buffer) {
                const bytes = new Uint8Array(buffer);
                let str = '';
                for (let i = 0; i < bytes.length; i++) str += String.fromCharCode(bytes[i]);
                return btoa(str).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
            }

            if (deviceInput) deviceInput.value = getDeviceId();

            pin.addEventListener('input', function () {
                this.value = this.value.replace(/\D/g, '').slice(0, 6);
            });

            eye.addEventListener('click', function () {
                const show = pin.type === 'password';
                pin.type = show ? 'text' : 'password';
                eye.setAttribute('aria-label', show ? 'Hide PIN' : 'Show PIN');
                eyeIcon.className = show ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
            });

            form.addEventListener('submit', function () {
                if (!pin.value) return;
                if (deviceInput && !deviceInput.value) deviceInput.value = getDeviceId();
                submit.disabled = true;
                submit.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i><span>Verifying…</span>';
            });

            // Native wrapper callback hook (e.g. Android BiometricPrompt -> JS)
            window.onNativeBiometricResult = function (success, signedAssertion = '') {
                if (!success) {
                    bioButton.disabled = false;
                    setBioNote('Fingerprint cancelled or failed. Please enter your PIN.', 'err');
                    pin.focus();
                    return;
                }
                setBioNote('Fingerprint verified. Completing sign-in…', 'ok');
                authMethodInput.value = 'biometric_native';
                fetch('/api/biometric/verify', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf
                    },
                    body: JSON.stringify({
                        mode: 'native',
                        device_id: getDeviceId(),
                        assertion: signedAssertion
                    })
                })
                .then(r => r.json())
                .then(data => {
                    if (data && data.verified) {
                        window.location.href = data.redirect_url || '{{ route('user.dashboard') }}';
                    } else {
                        throw new Error(data?.message || 'Verification failed');
                    }
                })
                .catch(() => {
                    bioButton.disabled = false;
                    setBioNote('Could not verify biometric token on server. Enter PIN.', 'err');
                });
            };

            async function runWebAuthnBiometric() {
                if (!window.PublicKeyCredential || !navigator.credentials) {
                    return false;
                }
                const challengeRes = await fetch('/api/biometric/challenge', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf
                    },
                    body: JSON.stringify({ device_id: getDeviceId() })
                });
                if (!challengeRes.ok) return false;
                const options = await challengeRes.json();
                if (!options || !options.challenge) return false;

                const publicKey = {
                    challenge: base64UrlToBuffer(options.challenge),
                    timeout: options.timeout || 60000,
                    rpId: options.rpId || window.location.hostname,
                    userVerification: 'required',
                    allowCredentials: (options.allowCredentials || []).map(c => ({
                        type: 'public-key',
                        id: base64UrlToBuffer(c.id)
                    }))
                };

                const cred = await navigator.credentials.get({ publicKey });
                if (!cred) return false;

                const verifyRes = await fetch('/api/biometric/verify', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf
                    },
                    body: JSON.stringify({
                        mode: 'webauthn',
                        device_id: getDeviceId(),
                        credential: {
                            id: cred.id,
                            rawId: bufferToBase64Url(cred.rawId),
                            type: cred.type,
                            response: {
                                authenticatorData: bufferToBase64Url(cred.response.authenticatorData),
                                clientDataJSON: bufferToBase64Url(cred.response.clientDataJSON),
                                signature: bufferToBase64Url(cred.response.signature),
                                userHandle: cred.response.userHandle ? bufferToBase64Url(cred.response.userHandle) : null
                            }
                        }
                    })
                });
                const result = await verifyRes.json();
                if (verifyRes.ok && result && result.verified) {
                    setBioNote('Fingerprint verified. Redirecting…', 'ok');
                    window.location.href = result.redirect_url || '{{ route('user.dashboard') }}';
                    return true;
                }
                return false;
            }

        bioButton.addEventListener('click', async function () {
                bioButton.disabled = true;
                setBioNote('Waiting for fingerprint sensor…');

                try {
                    if (window.Android && typeof window.Android.authenticateBiometric === 'function') {
                        window.Android.authenticateBiometric(getDeviceId());
                        return;
                    }
                    if (window.BiometricBridge && typeof window.BiometricBridge.authenticate === 'function') {
                        window.BiometricBridge.authenticate(getDeviceId());
                        return;
                    }

                    const ok = await runWebAuthnBiometric();
                    if (!ok) {
                        bioButton.disabled = false;
                        setBioNote('Biometric login is not enrolled on this device yet. Use your PIN.', 'err');
                        pin.focus();
                    }
                } catch (err) {
                    bioButton.disabled = false;
                    setBioNote('Fingerprint cancelled or unavailable. Please enter your PIN.', 'err');
                    pin.focus();
                }
            });
        })();
    </script>
</body>
</html>