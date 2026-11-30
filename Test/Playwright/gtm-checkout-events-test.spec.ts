import {test, expect, configureGtm, addProductToCart, GTM_ID, DataLayer} from '@yireo-googletagmanager/gtm-objects';
import {Page} from '@playwright/test';

async function gotoLumaCheckout(page: Page, dataLayer: DataLayer) {
    await page.goto('/checkout/');
    await page.waitForLoadState('networkidle').catch(() => undefined);

    const hasRequireJs = await page.evaluate(() => typeof (window as any).require === 'function');
    expect(hasRequireJs, 'Luma checkout is loaded').toBe(true);
    await dataLayer.expectContainerLoaded(GTM_ID);
}

test.describe('GTM Hyvä Checkout events (Luma)', function () {
    test.beforeEach(async function ({page}) {
        await configureGtm(page, {product: true});
        await addProductToCart(page);
    });

    test('does not render the Hyvä Checkout data layer block', async function ({page, dataLayer}) {
        await gotoLumaCheckout(page, dataLayer);

        expect(await page.content()).not.toContain("'Hyva Checkout'");
    });

    test('does not listen to ga:trigger-event', async function ({page, dataLayer}) {
        await gotoLumaCheckout(page, dataLayer);

        await page.evaluate(() => {
            window.dispatchEvent(new CustomEvent('ga:trigger-event', {detail: [{event: 'gtm2_hyva_test'}]}));
        });

        await dataLayer.event('gtm2_hyva_test').notToBePushed();
    });

    test('pushes no Hyvä Checkout events and causes no Magewire errors', async function ({page, dataLayer}) {
        const consoleErrors: string[] = [];
        page.on('console', message => {
            if (message.type() === 'error' && /magewire/i.test(message.text())) {
                consoleErrors.push(message.text());
            }
        });

        await gotoLumaCheckout(page, dataLayer);

        expect(await dataLayer.event('begin_checkout').count()).toBeLessThanOrEqual(1);
        await dataLayer.event('add_shipping_info').notToBePushed({wait: 0});
        await dataLayer.event('add_payment_info').notToBePushed({wait: 0});
        await dataLayer.expectNoDuplicateEvents();
        expect(consoleErrors, 'No Magewire errors').toEqual([]);
    });
});
