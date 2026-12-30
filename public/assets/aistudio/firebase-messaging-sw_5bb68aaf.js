'use strict';

/**
 * TELECOM SERVER PRO
 * Firebase Cloud Messaging Service Worker
 * Firebase SDK: 10.13.2
 */

importScripts(
    'https://www.gstatic.com/firebasejs/10.13.2/firebase-app-compat.js'
);

importScripts(
    'https://www.gstatic.com/firebasejs/10.13.2/firebase-messaging-compat.js'
);

// ==========================================
// 1. FIREBASE CONFIGURATION
// ==========================================

const FIREBASE_CONFIG = {
    apiKey: 'AIzaSyDMTH8gTUMUTL-yAwcw1M0OrHIejjhOZCw',
    authDomain: 'mubarak-telecom-994d8.firebaseapp.com',
    projectId: 'mubarak-telecom-994d8',
    storageBucket: 'mubarak-telecom-994d8.firebasestorage.app',
    messagingSenderId: '876429774043',
    appId: '1:876429774043:web:ed923f72b9ce84566e90fe'
};

if (!firebase.apps.length) {
    firebase.initializeApp(FIREBASE_CONFIG);
}

const messaging = firebase.messaging();

// ==========================================
// 2. BRAND CONFIGURATION
// ==========================================

const DEFAULT_SITE_NAME = 'Telecom Server Pro';
const DEFAULT_SITE_LOGO = '/favicon.ico';
const DEFAULT_BADGE = '/favicon.ico';

const DEFAULT_BODY = 'আপনার জন্য নতুন নোটিফিকেশন এসেছে।';

// ==========================================
// 3. HELPER FUNCTIONS
// ==========================================

function getText(value, fallback = '') {
    if (typeof value === 'string') {
        const cleaned = value
            .replace(/[\u0000-\u001F\u007F-\u009F]/g, '')
            .trim();

        return cleaned || fallback;
    }

    if (typeof value === 'number' && Number.isFinite(value)) {
        return String(value);
    }

    return fallback;
}

function getSafeUrl(value, fallback = '/') {
    const raw = getText(value, fallback);

    try {
        const url = new URL(raw, self.location.origin);

        if (
            url.protocol !== 'https:' &&
            url.protocol !== 'http:'
        ) {
            return new URL(fallback, self.location.origin).href;
        }

        return url.href;

    } catch (error) {
        return new URL(fallback, self.location.origin).href;
    }
}

/**
 * Navigation must remain on this website.
 */
function getSafeNavigationUrl(value) {
    const safeUrl = getSafeUrl(value, '/');

    try {
        const parsed = new URL(safeUrl);

        if (parsed.origin !== self.location.origin) {
            return new URL('/', self.location.origin).href;
        }

        return parsed.href;

    } catch (error) {
        return new URL('/', self.location.origin).href;
    }
}

// ==========================================
// 4. BACKGROUND NOTIFICATION
// ==========================================

messaging.onBackgroundMessage(async function (payload) {
    const notificationData = payload?.notification || {};
    const customData = payload?.data || {};

    /*
     * Firebase automatically displays notification
     * payloads in the background.
     *
     * Do not display them again manually.
     *
     * For custom background notification display,
     * send data-only messages from your Laravel server.
     */

    if (payload?.notification) {
        return;
    }

    const siteName = getText(
        customData.site_name ||
        customData.siteName ||
        customData.app_name,
        DEFAULT_SITE_NAME
    );

    const title = getText(
        customData.title ||
        notificationData.title,
        siteName
    );

    const body = getText(
        customData.body ||
        notificationData.body,
        DEFAULT_BODY
    );

    const siteLogo = getSafeUrl(
        customData.site_logo ||
        customData.siteLogo ||
        customData.icon ||
        DEFAULT_SITE_LOGO,
        DEFAULT_SITE_LOGO
    );

    const badgeUrl = getSafeUrl(
        customData.badge ||
        customData.site_logo ||
        customData.siteLogo ||
        DEFAULT_BADGE,
        DEFAULT_BADGE
    );

    const targetUrl = getSafeNavigationUrl(
        customData.url ||
        customData.click_action ||
        '/'
    );

    const notificationId = getText(
        customData.notification_id,
        ''
    );

    const tag = getText(
        customData.tag,
        notificationId
            ? 'telecom-' + notificationId
            : 'telecom-' + Date.now()
    );

    const options = {
        body: body,
        icon: siteLogo,
        badge: badgeUrl,

        dir: 'auto',
        lang: getText(customData.lang, 'bn'),

        tag: tag,
        renotify: false,
        silent: false,

        data: {
            url: targetUrl,
            siteName: siteName,
            notificationId: notificationId,
            type: getText(customData.type, 'general')
        }
    };

    if (customData.image) {
        options.image = getSafeUrl(
            customData.image,
            siteLogo
        );
    }

    return self.registration.showNotification(
        title,
        options
    );
});

// ==========================================
// 5. NOTIFICATION CLICK HANDLER
// ==========================================

self.addEventListener(
    'notificationclick',
    function (event) {
        event.notification.close();

        const targetUrl = getSafeNavigationUrl(
            event.notification?.data?.url || '/'
        );

        event.waitUntil(
            clients.matchAll({
                type: 'window',
                includeUncontrolled: true
            }).then(async function (windowClients) {

                for (const client of windowClients) {
                    try {
                        const clientUrl = new URL(client.url);

                        if (
                            clientUrl.origin === self.location.origin &&
                            'focus' in client
                        ) {
                            await client.focus();

                            if (
                                'navigate' in client &&
                                client.url !== targetUrl
                            ) {
                                return client.navigate(targetUrl);
                            }

                            return client;
                        }

                    } catch (error) {
                        // Ignore invalid browser clients.
                    }
                }

                if (clients.openWindow) {
                    return clients.openWindow(targetUrl);
                }

                return undefined;
            })
        );
    }
);

// ==========================================
// 6. SERVICE WORKER LIFECYCLE
// ==========================================

self.addEventListener('install', function (event) {
    event.waitUntil(self.skipWaiting());
});

self.addEventListener('activate', function (event) {
    event.waitUntil(clients.claim());
});
