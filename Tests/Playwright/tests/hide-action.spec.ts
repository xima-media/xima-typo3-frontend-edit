import { test, expect } from '@playwright/test';
import { HoverMenu } from '../support/frontend-edit/hover-menu';
import { restoreHiddenContentElement } from '../support/frontend-edit/fixtures';

// "Quick Links" bullets element on the Home page — dedicated to this spec so it
// doesn't collide with the uid=2 element used by edit-menu.spec.ts / edit-action.spec.ts.
const CONTENT_ELEMENT_UID = 5;

test.describe('hide action', () => {
  test.afterEach(() => {
    restoreHiddenContentElement(CONTENT_ELEMENT_UID);
  });

  test('hides the content element via POST and reloads the page', async ({ page }) => {
    // See edit-menu.spec.ts: the listener must be registered before goto(), not after.
    const editInfoResponse = page.waitForResponse((response) => response.url().includes('/ajax/xima-frontend-edit/edit-information'));
    await page.goto('/');
    await editInfoResponse;

    const hoverMenu = new HoverMenu(page);
    await hoverMenu.openDropdown(CONTENT_ELEMENT_UID);

    // Not waitForURL('**/'): we start on '/', so that pattern already matches
    // the current URL and would resolve immediately. The hide action posts to
    // tce_db and then reloads, so waiting for the next 'load' event waits for
    // the page to come back without the hidden element.
    const hideEntry = hoverMenu.dropdown(CONTENT_ELEMENT_UID).locator('.hide');
    // State-changing actions must not be reachable through a plain link
    // (prefetching, speculation rules), so the entry is a button without href.
    await expect(hideEntry).toHaveJSProperty('tagName', 'BUTTON');
    await expect(hideEntry).not.toHaveAttribute('href');

    const commitRequest = page.waitForRequest((request) => request.url().includes('/record/commit'));
    await Promise.all([
      page.waitForEvent('load'),
      hideEntry.click(),
    ]);
    expect((await commitRequest).method()).toBe('POST');

    await expect(page.locator(`#c${CONTENT_ELEMENT_UID}`)).toHaveCount(0);
  });
});
