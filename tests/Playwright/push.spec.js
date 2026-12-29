const { test, expect } = require('@playwright/test');

test('worker discards stale and duplicate pushes and opens only local targets', async ({ page, context }) => {
  await page.goto('/en/login');
  await page.evaluate(async () => {
    await navigator.serviceWorker.register('/push-worker.js');
    await navigator.serviceWorker.ready;
  });
  const result = await context.serviceWorkers()[0].evaluate(async () => {
    const shown = [];
    const opened = [];
    self.registration.showNotification = async (title, options) => shown.push({title, ...options});
    self.clients.openWindow = async url => opened.push(url);
    const fire = (type, fields) => {
      let work;
      self.dispatchEvent(Object.assign(new Event(type), fields, {waitUntil: promise => { work = promise; }}));
      return work;
    };
    const payload = {
      id: 'a'.repeat(32), expiresAt: Math.floor(Date.now() / 1000) + 60,
      title: 'Family car', body: 'Message', target: {screen: 'board', carId: 7},
    };
    const push = value => fire('push', {data: {json: () => value}});
    await Promise.all([push(payload), push(payload)]);
    await push({...payload, id: 'b'.repeat(32), expiresAt: 1});
    await fire('notificationclick', {notification: {close() {}, data: shown[0].data}});
    await fire('notificationclick', {notification: {close() {}, data: {screen: 'https://example.org/', carId: 1}}});
    return {shown, opened};
  });
  expect(result.shown).toHaveLength(1);
  expect(result.shown[0].body).toBe('Message');
  expect(result.opened).toEqual(['/admin/push/open/7/board', '/admin/car/show'].map(path => new URL(path, page.url()).href));
});

test('profile registers and disconnects a browser with explicit permission', async ({ page }) => {
  await page.goto('/en/login');
  await page.getByLabel('Email').fill('a11y-user@test.local');
  await page.getByLabel('Password').fill('ScenarioPass123!');
  await page.getByRole('button', { name: 'Log In' }).click();
  await expect(page).toHaveURL(/\/admin\/car\/show$/);
  await page.goto('/admin/user/edit');
  const link = page.locator('a[href$="/admin/push"]');
  test.skip(!await link.count(), 'Set WEB_PUSH_KEYS on the test server to exercise opt-in.');
  await link.click();
  await page.evaluate(() => {
    Notification.requestPermission = async () => 'granted';
    PushManager.prototype.getSubscription = async () => null;
    PushManager.prototype.subscribe = async function (options) {
      if (!options.userVisibleOnly || options.applicationServerKey.length !== 65) throw Error();
      const p256dh = document.querySelector('#push-browser').dataset.key;
      return {toJSON: () => ({
        endpoint: 'https://fcm.googleapis.com/fcm/send/' + crypto.randomUUID(),
        keys: {auth: 'A'.repeat(22), p256dh},
      })};
    };
  });
  await page.locator('#push-name').fill('Desktop');
  await page.locator('#push-browser button').click();
  await expect(page.locator('#push-remove-current')).toContainText('Desktop');
  await page.locator('#push-remove-current button').click();
  await expect(page.locator('#push-remove-current')).toHaveCount(0);
});
