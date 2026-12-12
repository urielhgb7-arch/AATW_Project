import { expect, test } from '@playwright/test';

/**
 * US-43 : le socle du frontend tient debout dans un vrai navigateur.
 * Critères : /connexion affiche son titre, une adresse inconnue mène à la page introuvable, et
 * aucune page ne déborde horizontalement, y compris sur un téléphone de 360 px (US-41).
 */
const pages = ['/', '/connexion', '/adresse-inconnue'];

test('la page de connexion affiche son titre', async ({ page }) => {
  await page.goto('/connexion');

  await expect(page.getByRole('heading', { name: 'Accéder à votre espace' })).toBeVisible();
});

test('une adresse inconnue affiche la page introuvable', async ({ page }) => {
  await page.goto('/adresse-inconnue');

  await expect(page.getByRole('heading', { name: 'Page introuvable' })).toBeVisible();
  await expect(page.getByRole('link', { name: /Retour/ })).toBeVisible();
});

for (const path of pages) {
  test(`aucun défilement horizontal sur ${path}`, async ({ page }) => {
    await page.goto(path);

    const overflows = await page.evaluate(() => {
      const root = document.documentElement;

      return root.scrollWidth > root.clientWidth;
    });

    expect(overflows).toBe(false);
  });
}
