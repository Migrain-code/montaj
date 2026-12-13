/*
 * Panelin her sayfasında çalışır: service worker'ı kaydeder ve bu cihazın bildirim
 * aboneliğini sunucuyla eşitler. Açma/kapama düğmeleri Bildirimler sayfasındadır
 * (resources/views/filament/pages/push-notifications.blade.php) ve window.adminPush'u kullanır.
 */
(() => {
    const meta = (name) => document.querySelector(`meta[name="${name}"]`)?.content || '';

    const toKey = (base64) => {
        const padded = (base64 + '='.repeat((4 - (base64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
        return Uint8Array.from(atob(padded), (c) => c.charCodeAt(0));
    };

    const sameKey = (subscription, key) => {
        const current = subscription.options && subscription.options.applicationServerKey;
        if (!current) return true;
        const a = new Uint8Array(current);
        const b = toKey(key);
        return a.length === b.length && a.every((v, i) => v === b[i]);
    };

    const request = (method, body) => fetch('/admin/push/subscription', {
        method,
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': meta('csrf-token'),
        },
        body: JSON.stringify(body),
    }).then((response) => {
        if (!response.ok) throw new Error('Sunucu aboneliği kaydedemedi (' + response.status + ').');
        return response;
    });

    const isIos = /iPhone|iPad|iPod/.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const isStandalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    const supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

    const registration = supported
        ? navigator.serviceWorker.register('/admin-sw.js', { scope: '/admin' })
        : Promise.reject(new Error('unsupported'));
    registration.catch(() => {});

    const api = {
        isIos,
        isStandalone,
        supported,

        /** unsupported | ios-install | denied | on | off */
        async state() {
            if (!supported) return isIos && !isStandalone ? 'ios-install' : 'unsupported';
            if (Notification.permission === 'denied') return 'denied';
            const reg = await registration;
            const subscription = await reg.pushManager.getSubscription();
            return subscription && Notification.permission === 'granted' ? 'on' : 'off';
        },

        async endpoint() {
            if (!supported) return null;
            const subscription = await (await registration).pushManager.getSubscription();
            return subscription ? subscription.endpoint : null;
        },

        /** Düğmeye basınca çağrılır: izin ister, abone olur, sunucuya kaydeder. */
        async enable() {
            const key = meta('webpush-key');
            const permission = await Notification.requestPermission();
            if (permission !== 'granted') return permission === 'denied' ? 'denied' : 'off';

            const reg = await registration;
            let subscription = await reg.pushManager.getSubscription();
            if (subscription && !sameKey(subscription, key)) {
                await subscription.unsubscribe();
                subscription = null;
            }
            subscription ??= await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: toKey(key) });

            await request('POST', { ...subscription.toJSON(), contentEncoding: 'aes128gcm' });
            sessionStorage.setItem('push-synced', meta('webpush-session') + subscription.endpoint);
            return 'on';
        },

        async disable() {
            const reg = await registration;
            const subscription = await reg.pushManager.getSubscription();
            if (!subscription) return 'off';
            await request('DELETE', { endpoint: subscription.endpoint }).catch(() => {});
            await subscription.unsubscribe();
            sessionStorage.removeItem('push-synced');
            return 'off';
        },
    };

    window.adminPush = api;

    /*
     * Sessiz eşitleme: izin verilmiş ve tarayıcıda abonelik varsa, oturum başına bir kez
     * sunucuya bildirilir. Çıkış yapınca sunucudaki kayıt silinir; yeniden girince bu
     * adım kaydı geri getirir. Anahtar değiştiyse abonelik yenilenir.
     */
    if (supported && meta('webpush-key') && Notification.permission === 'granted') {
        registration.then(async (reg) => {
            let subscription = await reg.pushManager.getSubscription();
            if (!subscription) return;

            const key = meta('webpush-key');
            if (!sameKey(subscription, key)) {
                await subscription.unsubscribe();
                subscription = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: toKey(key) });
            }

            const marker = meta('webpush-session') + subscription.endpoint;
            if (sessionStorage.getItem('push-synced') === marker) return;

            await request('POST', { ...subscription.toJSON(), contentEncoding: 'aes128gcm' });
            sessionStorage.setItem('push-synced', marker);
        }).catch(() => {});
    }
})();
