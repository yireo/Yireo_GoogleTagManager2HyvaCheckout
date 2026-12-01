import {test, expect, configureHyvaGtm, addProductToCart} from '@yireo-googletagmanager/gtm-objects';
import {Locator, Page} from '@playwright/test';

const config = {
    'hyva_themes_checkout/general/checkout': 'default',
    'carriers/flatrate/active': 1,
    'carriers/flatrate/type': 'O',
    'carriers/flatrate/price': 5,
    'carriers/flatrate/handling_fee': 0,
    'carriers/freeshipping/active': 1,
    'carriers/freeshipping/free_shipping_subtotal': 0,
    'payment/checkmo/active': 1,
    'payment/banktransfer/active': 1,
};

const address = {
    email: 'gtm2-hyva-checkout@example.com',
    firstname: 'Playwright',
    lastname: 'Tester',
    street: 'Teststreet 1',
    city: 'Austin',
    postcode: '73301',
    country_id: 'US',
    region_id: 57,
    telephone: '0123456789',
};

async function gotoHyvaCheckout(page: Page) {
    await page.goto('/checkout/');
    await page.waitForLoadState('networkidle').catch(() => undefined);

    const hasHyvaCheckout = await page.evaluate(() => typeof (window as any).hyvaCheckout !== 'undefined');
    test.skip(!hasHyvaCheckout, 'Hyvä Checkout is not installed');
}

async function selectMethod(page: Page, option: Locator) {
    await expect(option).toBeAttached();
    await option.check({force: true});
    await page.waitForLoadState('networkidle').catch(() => undefined);
}

function shippingOptions(page: Page): Locator {
    return page.locator('input[type="radio"][id^="shipping-method-option-"]');
}

function paymentOptions(page: Page): Locator {
    return page.locator('input[type="radio"][id^="payment-method-option-"]');
}

function trackServerErrors(page: Page): number[] {
    const serverErrors: number[] = [];
    page.on('response', response => {
        if (response.request().method() === 'POST' && response.status() >= 500) {
            serverErrors.push(response.status());
        }
    });

    return serverErrors;
}

test.describe('GTM Hyvä Checkout events', function () {
    test.beforeEach(async function ({page}) {
        await configureHyvaGtm(page, {config, product: true});
        await addProductToCart(page);
        await configureHyvaGtm(page, {config, address});
    });

    test('pushes begin_checkout once with the cart items', async function ({page, dataLayer}) {
        await gotoHyvaCheckout(page);

        const beginCheckout = await dataLayer.event('begin_checkout').toHaveValidEcommerce();
        beginCheckout.expectItemCount(1);
        await dataLayer.event('begin_checkout').toBePushedTimes(1);
    });

    test('pushes add_shipping_info once per selected shipping method', async function ({page, dataLayer}) {
        const serverErrors = trackServerErrors(page);
        await gotoHyvaCheckout(page);
        await dataLayer.event('begin_checkout').toBePushed();

        await expect(shippingOptions(page).first()).toBeAttached();
        expect(await shippingOptions(page).count(), 'Two shipping methods').toBeGreaterThanOrEqual(2);

        await selectMethod(page, page.locator('#shipping-method-option-flatrate_flatrate'));
        await dataLayer.event('add_shipping_info', {ecommerce: {shipping_tier: 'flatrate_flatrate'}}).toBePushed();

        await selectMethod(page, page.locator('#shipping-method-option-freeshipping_freeshipping'));
        await dataLayer.event('add_shipping_info', {ecommerce: {shipping_tier: 'freeshipping_freeshipping'}}).toBePushed();

        await selectMethod(page, page.locator('#shipping-method-option-freeshipping_freeshipping'));
        await dataLayer.event('add_shipping_info', {ecommerce: {shipping_tier: 'freeshipping_freeshipping'}}).toBePushedTimes(1);

        expect(serverErrors, 'No server errors').toEqual([]);
    });

    test('pushes add_payment_info once per selected payment method', async function ({page, dataLayer}) {
        const serverErrors = trackServerErrors(page);
        await gotoHyvaCheckout(page);
        await dataLayer.event('begin_checkout').toBePushed();

        await selectMethod(page, page.locator('#shipping-method-option-flatrate_flatrate'));
        await expect(paymentOptions(page).first()).toBeAttached();

        await selectMethod(page, page.locator('#payment-method-option-checkmo'));
        const checkmo = await dataLayer.event('add_payment_info', {ecommerce: {payment_type: 'checkmo'}}).toBePushed();
        checkmo.expectValidEcommerce();

        await selectMethod(page, page.locator('#payment-method-option-banktransfer'));
        await dataLayer.event('add_payment_info', {ecommerce: {payment_type: 'banktransfer'}}).toBePushed();

        await selectMethod(page, page.locator('#payment-method-option-banktransfer'));
        await dataLayer.event('add_payment_info', {ecommerce: {payment_type: 'banktransfer'}}).toBePushedTimes(1);

        expect(serverErrors, 'No server errors').toEqual([]);
    });

    test('pushes a selected method again after reloading the checkout', async function ({page, dataLayer}) {
        await gotoHyvaCheckout(page);
        await selectMethod(page, page.locator('#shipping-method-option-flatrate_flatrate'));
        await dataLayer.event('add_shipping_info', {ecommerce: {shipping_tier: 'flatrate_flatrate'}}).toBePushed();

        await page.reload();
        await page.waitForLoadState('networkidle').catch(() => undefined);
        await dataLayer.event('begin_checkout').toBePushed();

        await page.evaluate(() => (window as any).Magewire.dispatch('shipping_method_selected', {}));
        await dataLayer.event('add_shipping_info', {ecommerce: {shipping_tier: 'flatrate_flatrate'}}).toBePushedTimes(1);
        await dataLayer.expectNoDuplicateEvents();
    });

    test('pushes shipping and payment methods already set on the quote on page load', async function ({page, dataLayer}) {
        const serverErrors = trackServerErrors(page);
        await gotoHyvaCheckout(page);
        await selectMethod(page, page.locator('#shipping-method-option-flatrate_flatrate'));
        await expect(paymentOptions(page).first()).toBeAttached();
        await selectMethod(page, page.locator('#payment-method-option-checkmo'));
        await dataLayer.event('add_payment_info', {ecommerce: {payment_type: 'checkmo'}}).toBePushed();

        await page.reload();
        await page.waitForLoadState('networkidle').catch(() => undefined);

        await dataLayer.event('begin_checkout').toBePushedTimes(1);
        const shipping = await dataLayer.event('add_shipping_info', {ecommerce: {shipping_tier: 'flatrate_flatrate'}}).toBePushed();
        shipping.expectValidEcommerce();
        const payment = await dataLayer.event('add_payment_info', {ecommerce: {payment_type: 'checkmo'}}).toBePushed();
        payment.expectValidEcommerce();

        await page.evaluate(() => {
            (window as any).Magewire.dispatch('shipping_method_selected', {});
            (window as any).Magewire.dispatch('payment_method_selected', {});
        });
        await page.waitForLoadState('networkidle').catch(() => undefined);
        await dataLayer.event('add_shipping_info').toBePushedTimes(1);
        await dataLayer.event('add_payment_info').toBePushedTimes(1);
        await dataLayer.expectNoDuplicateEvents();

        expect(serverErrors, 'No server errors').toEqual([]);
    });
});

test.describe('GTM Hyvä Checkout events (GTM disabled)', function () {
    test('does not render the data layer block', async function ({page, dataLayer}) {
        const disabledConfig = {...config, 'googletagmanager2/settings/enabled': 0};
        await configureHyvaGtm(page, {config: disabledConfig, product: true});
        await addProductToCart(page);

        await gotoHyvaCheckout(page);

        expect(await page.content()).not.toContain("'Hyva Checkout'");
        await dataLayer.event('begin_checkout').notToBePushed({wait: 0});
    });
});
