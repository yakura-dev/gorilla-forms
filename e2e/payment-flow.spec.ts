import { test, expect } from '@playwright/test';

test.describe('Payment Flow Security', () => {
  test('PayPal create-order rejects invalid or inaccessible forms', async ({ request }) => {
    const response = await request.post(
      '/wp-json/yakura-gorilla-forms/v1/payments/paypal/create-order',
      {
        data: {
          form_id: 999999,
          amount: '29.99',
          currency: 'USD',
        },
      },
    );

    expect(response.status()).toBeGreaterThanOrEqual(400);
  });

  test('PayPal capture-order rejects missing order_id', async ({ request }) => {
    const response = await request.post(
      '/wp-json/yakura-gorilla-forms/v1/payments/paypal/capture-order',
      {
        data: {
          form_id: 999999,
        },
      },
    );

    expect(response.status()).toBeGreaterThanOrEqual(400);
  });

  test('Stripe webhook rejects invalid or empty signatures', async ({ request }) => {
    const response = await request.post(
      '/wp-json/yakura-gorilla-forms/v1/payments/stripe/webhook',
      {
        data: {
          type: 'payment_intent.succeeded',
          data: { object: { id: 'pi_fake' } },
        },
      },
    );

    expect(response.status()).toBeGreaterThanOrEqual(400);
  });

  test('Stripe webhook rejects explicitly invalid signatures', async ({ request }) => {
    const response = await request.post(
      '/wp-json/yakura-gorilla-forms/v1/payments/stripe/webhook',
      {
        data: {
          type: 'payment_intent.succeeded',
          data: { object: { id: 'pi_fake' } },
        },
        headers: {
          'Stripe-Signature': 't=1234,v1=invalid_signature_value',
        },
      },
    );

    expect(response.status()).toBeGreaterThanOrEqual(400);
  });

  test('Refund endpoint requires admin authentication', async () => {
    const { request } = await import('@playwright/test');
    const ctx = await request.newContext({
      baseURL: process.env.BASE_URL || 'http://localhost:8888',
    });

    try {
      const response = await ctx.post('/wp-json/yakura-gorilla-forms/v1/payments/refund', {
        data: {
          entry_id: 1,
          amount: '10.00',
          reason: 'Customer request',
        },
      });

      expect(response.status()).toBeGreaterThanOrEqual(400);
    } finally {
      await ctx.dispose();
    }
  });
});
