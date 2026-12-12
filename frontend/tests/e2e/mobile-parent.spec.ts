import { expect, test, type Page } from '@playwright/test';

/**
 * US-41 : parcours du parent sur un téléphone de 360 px (projet Playwright `mobile-360`).
 * Connexion avec le compte de démonstration des mocks, arrivée sur la page du parent, retour à l'accueil.
 * À chaque étape : aucun défilement horizontal et des cibles tactiles d'au moins 44 px.
 */
test.skip(({ viewport }) => (viewport?.width ?? 0) > 360, 'Parcours réservé au projet mobile-360.');

async function expectMobileFriendly(page: Page) {
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expect(overflow, 'défilement horizontal').toBeLessThanOrEqual(0);

  const smallTargets = await page.evaluate(() =>
    Array.from(document.querySelectorAll<HTMLElement>('button, a[href], input:not([type="hidden"]), select, textarea'))
      .filter((element) => {
        const box = element.getBoundingClientRect();
        if (box.width === 0 && box.height === 0) return false; // élément masqué
        const type = element.getAttribute('type');
        const min = type === 'checkbox' || type === 'radio' ? 24 : 44;
        return box.height < min;
      })
      .map((element) => `${element.tagName.toLowerCase()} « ${(element.textContent || element.getAttribute('aria-label') || element.getAttribute('name') || '').trim()} » : ${Math.round(element.getBoundingClientRect().height)} px`),
  );
  expect(smallTargets, 'cibles tactiles de moins de 44 px').toEqual([]);
}

test('le parent se connecte et navigue en 360 px', async ({ page }) => {
  await page.goto('/connexion');
  await expect(page.getByRole('heading', { name: 'Accéder à votre espace' })).toBeVisible();
  await expectMobileFriendly(page);

  await page.getByLabel('Adresse e-mail', { exact: true }).fill('parent@lesflamboyants.bj');
  await page.getByLabel('Mot de passe', { exact: true }).fill('parent2025');
  await page.getByRole('button', { name: /Se connecter/ }).click();

  await expect(page).toHaveURL(/\/espace-parent$/);
  await expectMobileFriendly(page);

  await page.goto('/');
  await expect(page.getByText(/Connecté : Mawuli Houénou/)).toBeVisible();
  await expectMobileFriendly(page);
});
