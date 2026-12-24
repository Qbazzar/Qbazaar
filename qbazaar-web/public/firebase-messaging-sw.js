/**
 * Firebase Cloud Messaging service worker — background web push.
 *
 * Service workers can't consume ES modules from npm, so this uses the compat
 * importScripts builds. The pin below must equal the installed `firebase`
 * version in package-lock.json, so the page and the worker run the same SDK.
 *
 * Service workers also can't read NEXT_PUBLIC_ env, so `lib/push/fcm.ts`
 * forwards the public Firebase config in the registration URL query string
 * (`/firebase-messaging-sw.js?config=<encoded JSON>`). Env stays the single
 * source of truth; nothing is hardcoded here. When the config is absent or
 * malformed the worker installs as an inert no-op.
 */
importScripts(
  'https://www.gstatic.com/firebasejs/13.5.1/firebase-app-compat.js',
);
importScripts(
  'https://www.gstatic.com/firebasejs/13.5.1/firebase-messaging-compat.js',
);

function readConfigFromQueryString() {
  try {
    const params = new URLSearchParams(self.location.search);
    const raw = params.get('config');
    if (!raw) return null;
    const config = JSON.parse(raw);
    return config && config.apiKey && config.projectId && config.appId
      ? config
      : null;
  } catch (_err) {
    return null;
  }
}

const firebaseConfig = readConfigFromQueryString();

if (firebaseConfig) {
  firebase.initializeApp(firebaseConfig);
  const messaging = firebase.messaging();

  // Payload contract (qbazaar-api FCM channel): data-only —
  // data {title, body, category, cta_url}. No notification block, or the
  // firebase SDK would auto-display a duplicate alongside this one.
  messaging.onBackgroundMessage(function (payload) {
    // notification.* fallback exists only for Firebase-console test sends.
    const notification = payload.notification || {};
    const data = payload.data || {};
    self.registration.showNotification(data.title || notification.title || 'QBazaar', {
      body: data.body || notification.body || '',
      icon: '/brand/logo.png',
      data: { cta_url: data.cta_url || '/' },
    });
  });
}

self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  const rawUrl =
    (event.notification.data && event.notification.data.cta_url) || '/';
  // The worker cannot know whether payments are on. Links into the wallet or
  // paid promotion go through a page that sends them on, or to the
  // notifications when those pages are off, so a delivered push never opens a 404.
  const ctaUrl = /^(https?:\/\/[^/]+)?\/account\/(wallet|promotions|ads\/[^/?#]+\/promote)(?![^/?#])/.test(rawUrl)
    ? '/account/link?to=' + encodeURIComponent(rawUrl.replace(/^https?:\/\/[^/]+/, ''))
    : rawUrl;

  event.waitUntil(
    clients
      .matchAll({ type: 'window', includeUncontrolled: true })
      .then(function (windowClients) {
        // Prefer focusing an existing QBazaar tab over spawning another one.
        for (const client of windowClients) {
          if ('focus' in client) {
            if ('navigate' in client) {
              // navigate() rejects for uncontrolled clients or cross-origin
              // cta_urls — swallow it, focusing the tab is still the win.
              client.navigate(ctaUrl).catch(function () {});
            }
            return client.focus();
          }
        }
        return clients.openWindow(ctaUrl);
      }),
  );
});
