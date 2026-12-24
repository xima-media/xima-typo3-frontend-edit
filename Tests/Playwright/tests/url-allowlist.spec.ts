import { test, expect } from '@playwright/test';
import { HoverMenu } from '../support/frontend-edit/hover-menu';

// "About This Demo" text element on the Home page (Tests/Acceptance/Fixtures/demo-content.sql).
const CONTENT_ELEMENT_UID = 2;

type EditInformation = {
  contentElements: Record<string, { menu: { children: Record<string, { url?: string }> } }>;
};

// URLs added by third-party PSR-14 listeners reach the client unfiltered, so the
// client applies the same allowlist as AdditionalDataHandler::isSafeUrl():
// relative or http(s) only.
test('menu entries only link to relative or http(s) URLs', async ({ page }) => {
  await page.route('**/ajax/xima-frontend-edit/edit-information**', async (route) => {
    const response = await route.fetch();
    const json = (await response.json()) as EditInformation;
    const { children } = json.contentElements[String(CONTENT_ELEMENT_UID)].menu;
    children.info.url = 'mailto:editor@example.com';
    children.history.url = '//foreign.example/path';
    children.move.url = '/typo3/record/move?id=1';
    await route.fulfill({ response, json });
  });

  const editInfoResponse = page.waitForResponse((response) => response.url().includes('/ajax/xima-frontend-edit/edit-information'));
  await page.goto('/');
  await editInfoResponse;

  const hoverMenu = new HoverMenu(page);
  await hoverMenu.openDropdown(CONTENT_ELEMENT_UID);
  const dropdown = hoverMenu.dropdown(CONTENT_ELEMENT_UID);

  await expect(dropdown.locator('a.info')).not.toHaveAttribute('href');
  await expect(dropdown.locator('a.history')).not.toHaveAttribute('href');
  await expect(dropdown.locator('a.move')).toHaveAttribute('href', '/typo3/record/move?id=1');
});
