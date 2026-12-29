const form = document.querySelector('#push-browser');
if (form) {
    const button = form.querySelector('button');
    const status = form.querySelector('[role=status]');
    if (!window.isSecureContext || !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        status.textContent = form.dataset.unsupported;
    } else {
        button.disabled = false;
        form.addEventListener('submit', async event => {
            event.preventDefault();
            status.textContent = '';
            button.disabled = true;
            try {
                if (await Notification.requestPermission() !== 'granted') {
                    status.textContent = form.dataset.denied;
                    return;
                }
                await navigator.serviceWorker.register(form.dataset.worker);
                const {pushManager} = await navigator.serviceWorker.ready;
                const encoded = form.dataset.key.replace(/-/g, '+').replace(/_/g, '/');
                const key = Uint8Array.from(atob(encoded), c => c.charCodeAt(0));
                let subscription = await pushManager.getSubscription();
                if (subscription && !key.every((b, i) => new Uint8Array(subscription.options.applicationServerKey)[i] === b)) {
                    await subscription.unsubscribe();
                    subscription = null;
                }
                subscription ??= await pushManager.subscribe({userVisibleOnly: true, applicationServerKey: key});
                const {endpoint, keys} = subscription.toJSON();
                const data = new FormData(form);
                data.set('endpoint', endpoint);
                data.set('auth', keys.auth);
                data.set('p256dh', keys.p256dh);
                const response = await fetch(form.action, {method: 'POST', body: data, redirect: 'error'});
                if (response.status !== 204) {
                    if (response.status === 409) await subscription.unsubscribe();
                    throw new Error();
                }
                location.reload();
            } catch {
                status.textContent = form.dataset.error;
            } finally {
                button.disabled = false;
            }
        });
    }
}
document.querySelector('#push-remove-current')?.addEventListener('submit', async event => {
    event.preventDefault();
    const remove = event.currentTarget;
    try {
        const registration = await navigator.serviceWorker?.getRegistration();
        const subscription = await registration?.pushManager.getSubscription();
        await subscription?.unsubscribe();
    } finally {
        remove.submit();
    }
});
