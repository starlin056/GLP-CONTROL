<?php

namespace App\Http\Controllers;

use App\Models\CheckoutOrder;
use App\Models\Company;
use App\Models\User;
use App\Services\Payments\LicenseRenewalCheckoutFactory;
use App\Services\Payments\PayPalApiClient;
use App\Services\Payments\PayPalCheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PayPalCheckoutController extends Controller
{
    public function createLicenseOrder(
        Request $request,
        LicenseRenewalCheckoutFactory $factory,
        PayPalCheckoutService $paypalCheckout,
    ): JsonResponse {
        abort_unless(app(PayPalApiClient::class)->available(), 503);

        $data = $request->validate([
            'renewal_period' => ['required', 'in:1_month,1_year'],
        ]);

        $user = $request->user();
        $company = $user->company;
        abort_unless($company, 404);

        $plan = $factory->resolvePlan($company);
        $created = $factory->createPayPalRenewalOrder($company, $user, $plan, $data['renewal_period'], $request);

        return response()->json($paypalCheckout->createPayPalOrderForCheckout($created['order']));
    }

    public function captureLicense(Request $request, PayPalCheckoutService $paypalCheckout): JsonResponse
    {
        $data = $request->validate([
            'checkout_order_uuid' => ['required', 'uuid'],
            'paypal_order_id' => ['required', 'string', 'max:40'],
        ]);

        $user = $request->user();
        $order = CheckoutOrder::where('uuid', $data['checkout_order_uuid'])
            ->where('company_id', $user->company_id)
            ->where('payment_method', 'paypal')
            ->firstOrFail();

        $result = $paypalCheckout->captureAndActivate($order, $data['paypal_order_id'], $user);

        return response()->json([
            'status' => $result['status'],
            'already_activated' => $result['already_activated'],
            'redirect' => route('license.pay'),
            'message' => $result['already_activated']
                ? 'Su licencia ya estaba activada con este pago.'
                : 'Pago confirmado. Su licencia fue extendida correctamente.',
        ]);
    }

    public function createExpiredRenewalOrder(
        Request $request,
        Company $company,
        User $user,
        LicenseRenewalCheckoutFactory $factory,
        PayPalCheckoutService $paypalCheckout,
    ): JsonResponse {
        abort_unless($request->hasValidSignature(), 403);
        abort_unless((int) $user->company_id === (int) $company->id, 403);
        abort_unless(app(PayPalApiClient::class)->available(), 503);

        $data = $request->validate([
            'renewal_period' => ['required', 'in:1_month,1_year'],
        ]);

        $plan = $factory->resolvePlan($company);
        $created = $factory->createPayPalRenewalOrder($company, $user, $plan, $data['renewal_period'], $request);

        return response()->json($paypalCheckout->createPayPalOrderForCheckout($created['order']));
    }

    public function captureExpiredRenewal(
        Request $request,
        Company $company,
        User $user,
        PayPalCheckoutService $paypalCheckout,
    ): JsonResponse {
        abort_unless($request->hasValidSignature(), 403);
        abort_unless((int) $user->company_id === (int) $company->id, 403);

        $data = $request->validate([
            'checkout_order_uuid' => ['required', 'uuid'],
            'paypal_order_id' => ['required', 'string', 'max:40'],
        ]);

        $order = CheckoutOrder::where('uuid', $data['checkout_order_uuid'])
            ->where('company_id', $company->id)
            ->where('payment_method', 'paypal')
            ->firstOrFail();

        $result = $paypalCheckout->captureAndActivate($order, $data['paypal_order_id'], $user);

        return response()->json([
            'status' => $result['status'],
            'already_activated' => $result['already_activated'],
            'redirect' => $request->fullUrl(),
            'message' => 'Pago confirmado. Puede iniciar sesión con su cuenta renovada.',
        ]);
    }

    public function showPublic(Request $request, CheckoutOrder $checkoutOrder, PayPalApiClient $paypal): View
    {
        abort_unless($checkoutOrder->hasValidPublicToken($request->query('token')), 403);
        abort_unless($checkoutOrder->payment_method === 'paypal', 404);
        abort_unless($paypal->available(), 503);

        return view('checkout.paypal', [
            'order' => $checkoutOrder->load('plan'),
            'clientId' => $paypal->clientId(),
            'sandbox' => config('payments.paypal.mode') !== 'live',
            'createOrderUrl' => route('checkout.paypal.order', ['checkoutOrder' => $checkoutOrder, 'token' => $request->query('token')]),
            'captureUrl' => route('checkout.paypal.capture', ['checkoutOrder' => $checkoutOrder, 'token' => $request->query('token')]),
        ]);
    }

    public function createPublicOrder(Request $request, CheckoutOrder $checkoutOrder, PayPalCheckoutService $paypalCheckout): JsonResponse
    {
        abort_unless($checkoutOrder->hasValidPublicToken($request->input('token')), 403);
        abort_unless($checkoutOrder->payment_method === 'paypal', 404);

        return response()->json($paypalCheckout->createPayPalOrderForCheckout($checkoutOrder));
    }

    public function capturePublic(Request $request, CheckoutOrder $checkoutOrder, PayPalCheckoutService $paypalCheckout): JsonResponse
    {
        abort_unless($checkoutOrder->hasValidPublicToken($request->input('token')), 403);

        $data = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'paypal_order_id' => ['required', 'string', 'max:40'],
        ]);

        $actor = $checkoutOrder->administrator ?? User::where('is_master', true)->where('active', true)->firstOrFail();
        $result = $paypalCheckout->captureAndActivate($checkoutOrder, $data['paypal_order_id'], $actor);

        return response()->json([
            'status' => $result['status'],
            'already_activated' => $result['already_activated'],
            'redirect' => route('checkout.show', ['checkoutOrder' => $checkoutOrder, 'token' => $data['token']]),
        ]);
    }
}
