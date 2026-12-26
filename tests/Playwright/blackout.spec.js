const { test, expect } = require('@playwright/test');

test('a one-day blackout shades only its date in month view', async ({ page }) => {
  test.setTimeout(60_000);
  await page.goto('/en/login');
  await page.getByLabel('Email').fill('a11y-user@test.local');
  await page.getByLabel('Password').fill('ScenarioPass123!');
  await page.getByRole('button', { name: 'Log In' }).click();
  await expect(page).toHaveURL(/\/admin\/car\/show$/);

  // The calendar uses UTC. Mid-month keeps both adjacent dates in the same view.
  const now = new Date();
  const date = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth() + 1, 15))
    .toISOString().slice(0, 10);
  const reason = `Playwright maintenance ${Date.now()}`;
  const settings = '/admin/car/blackout';
  await page.goto(settings);
  await page.locator('#car_blackout_form_startDate').fill(date);
  await page.locator('#car_blackout_form_endDate').fill(date);
  await page.locator('#car_blackout_form_reason').fill(reason);
  await page.locator('form[name="car_blackout_form"] button[type="submit"]').click();
  const entry = page.locator('li.list-group-item').filter({ hasText: reason });
  await expect(entry).toBeVisible();

  try {
    await page.goto('/admin/booking');
    await page.locator('.fc-next-button').click({ timeout: 15_000 });
    const cell = page.locator(`td[data-date="${date}"]`);
    const band = page.locator('.fc-bg-event.car-blackout').filter({ hasText: reason });
    await expect(cell.locator(band)).toBeVisible();
    await expect(band).toHaveCount(1);
    // FullCalendar can render a multi-day band as one element spanning several cells.
    const width = await band.evaluate(el => el.getBoundingClientRect().width);
    const cellWidth = await cell.evaluate(el => el.getBoundingClientRect().width);
    expect(Math.abs(width - cellWidth)).toBeLessThan(3);
  } finally {
    await page.goto(settings);
    await entry.getByRole('button').click();
    await expect(entry).toHaveCount(0);
  }
});
