import { test, expect } from '@playwright/test';

// "About This Demo" text element on the Home page (Tests/Acceptance/Fixtures/demo-content.sql).
const CONTENT_ELEMENT_UID = 2;

test('scrollToContent brings the edited element into view and is removed from the URL', async ({ page }) => {
  // A short viewport guarantees the element is not visible without scrolling.
  await page.setViewportSize({ width: 800, height: 200 });
  const editInfoResponse = page.waitForResponse((response) => response.url().includes('/ajax/xima-frontend-edit/edit-information'));
  await page.goto(`/?scrollToContent=${CONTENT_ELEMENT_UID}`);
  await editInfoResponse;

  await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(0);
  expect(new URL(page.url()).searchParams.has('scrollToContent')).toBe(false);
});

test('a non-numeric scrollToContent is removed from the URL without scrolling', async ({ page }) => {
  await page.setViewportSize({ width: 800, height: 200 });
  const editInfoResponse = page.waitForResponse((response) => response.url().includes('/ajax/xima-frontend-edit/edit-information'));
  await page.goto('/?scrollToContent=abc');
  await editInfoResponse;

  await expect.poll(() => new URL(page.url()).searchParams.has('scrollToContent')).toBe(false);
  expect(await page.evaluate(() => window.scrollY)).toBe(0);
});
