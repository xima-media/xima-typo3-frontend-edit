import { test, expect } from '@playwright/test';
import { HoverMenu } from '../support/frontend-edit/hover-menu';

// "About This Demo" text element on the Home page (Tests/Acceptance/Fixtures/demo-content.sql).
const CONTENT_ELEMENT_UID = 2;

test('edit menu opens on hover with the default actions', async ({ page }) => {
  // Start listening BEFORE navigating: the editInformation fetch fires during
  // FrontendEdit.bootstrap() (on DOMContentLoaded), which can complete before
  // page.goto()'s default 'load' wait resolves. Awaiting goto() first would
  // race past the response and hang for the full timeout.
  const editInfoResponse = page.waitForResponse((response) => response.url().includes('/ajax/xima-frontend-edit/edit-information'));
  await page.goto('/');
  await editInfoResponse;

  const hoverMenu = new HoverMenu(page);
  const toolbar = hoverMenu.toolbar(CONTENT_ELEMENT_UID);

  // The toolbar is always in the DOM; OverlayManager toggles it via opacity/
  // pointer-events on the TOOLBAR element itself (see
  // Resources/Public/Css/FrontendEdit.css: `.frontend-edit__toolbar { opacity: 0; }`,
  // `.frontend-edit__overlay--active .frontend-edit__toolbar { opacity: 1; }`) —
  // not display/visibility, and not on the child buttons. Two consequences:
  // (1) Playwright's toBeVisible()/toBeHidden() only check display/visibility +
  // bounding box, so they can't tell the two opacity states apart — assert
  // toHaveCSS('opacity', ...) instead. (2) CSS `opacity` is NOT inherited into
  // a descendant's own computed style (verified live: the toolbar reports
  // opacity 0 while its child edit button independently reports opacity 1) —
  // so the assertion must target the toolbar element, not editButton()/kebabButton().
  await expect(toolbar).toHaveCSS('opacity', '0');

  await hoverMenu.hover(CONTENT_ELEMENT_UID);
  await expect(toolbar).toHaveCSS('opacity', '1');

  await hoverMenu.kebabButton(CONTENT_ELEMENT_UID).click();
  const dropdown = hoverMenu.dropdown(CONTENT_ELEMENT_UID);
  await expect(dropdown).toBeVisible();
  await expect(dropdown.locator('[role="menuitem"]').first()).toBeVisible();
  await expect(dropdown.locator('.hide')).toBeVisible();
  await expect(dropdown.locator('.delete')).toBeVisible();
  await expect(dropdown.locator('.delete')).toHaveJSProperty('tagName', 'BUTTON');
  await expect(dropdown.locator('.delete')).not.toHaveAttribute('href');
});

test('the edit menu closes automatically once keyboard focus moves outside it', async ({ page }) => {
  const editInfoResponse = page.waitForResponse((response) => response.url().includes('/ajax/xima-frontend-edit/edit-information'));
  await page.goto('/');
  await editInfoResponse;

  const hoverMenu = new HoverMenu(page);
  await hoverMenu.openDropdown(CONTENT_ELEMENT_UID);

  const dropdown = hoverMenu.dropdown(CONTENT_ELEMENT_UID);
  await expect(dropdown).toBeVisible();
  await expect(dropdown.locator('[role="menuitem"]').first()).toBeFocused();

  // Every menu item has tabindex="-1" (roving focus, APG menu-button pattern),
  // so Tab never lands inside the menu - it must close itself via focusout
  // once focus actually leaves, or it stays open with no focus indicator
  // inside it.
  await page.locator('a[href="/about-us"]').first().focus();

  await expect(dropdown).toBeHidden();
});

test('clicking the kebab button while a menu item is focused closes the menu', async ({ page }) => {
  const editInfoResponse = page.waitForResponse((response) => response.url().includes('/ajax/xima-frontend-edit/edit-information'));
  await page.goto('/');
  await editInfoResponse;

  const hoverMenu = new HoverMenu(page);
  await hoverMenu.openDropdown(CONTENT_ELEMENT_UID);

  const dropdown = hoverMenu.dropdown(CONTENT_ELEMENT_UID);
  const kebab = hoverMenu.kebabButton(CONTENT_ELEMENT_UID);
  await expect(dropdown).toBeVisible();
  await expect(dropdown.locator('[role="menuitem"]').first()).toBeFocused();

  // Clicking the trigger fires focusout (focus leaves the item) BEFORE click.
  // If focusout closed the menu, the click handler would see a closed menu and
  // reopen it — so the trigger must toggle the open menu shut, not flicker it.
  await kebab.click();

  await expect(dropdown).toBeHidden();
  await expect(kebab).toHaveAttribute('aria-expanded', 'false');
});
