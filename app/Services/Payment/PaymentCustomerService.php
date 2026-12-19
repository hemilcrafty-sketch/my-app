<?php

namespace App\Services\Payment;

use App\Http\Controllers\Utils\HelperController;
use App\Models\UserData;
use App\Services\PaymentGateway;
use Cashfree\Model\CreateCustomerRequest;

class PaymentCustomerService
{
    public static function createUserPaymentGatewayRefId(UserData $user_data, mixed $number, PaymentGateway $paymentGateway): string|null
    {

        $cusIdUpdate = false;

        $gatewayType = $paymentGateway->name;
        $gatewayClient = $paymentGateway->client;

        if ($gatewayType === 'razorpay') {
            $paymentGatewayRefId = $user_data->razorpay_cus_id;
        } else if ($gatewayType === 'stripe') {
            $paymentGatewayRefId = $user_data->stripe_cus_id;
        } else if ($gatewayType === 'cashfree') {
            $existingCus = $user_data->gateway_customer_id[$gatewayType] ?? null;
            $paymentGatewayRefId = is_array($existingCus) ? ($existingCus['customer_id'] ?? null) : $existingCus;
        } else {
            $paymentGatewayRefId = $user_data->email;
        }

        $phone = null;

        if (empty($paymentGatewayRefId)) {
            $cusIdUpdate = true;

            $pattern = '/^[a-zA-Z ]{3,50}$/';
            $customer_name = $user_data->name;

            if (!preg_match($pattern, $customer_name)) {
                $customer_name = config('app.name', 'Customer');
            }

            if ($gatewayType === 'razorpay') {
                if (!$user_data->country_code) {
                    $cusRes = $gatewayClient->customer->create(array('fail_existing' => '0', 'name' => $customer_name, 'email' => $user_data->email));
                } else {
                    $cusRes = $gatewayClient->customer->create(array('fail_existing' => '0', 'name' => $customer_name, 'contact' => $user_data->country_code . $user_data->number));
                }
                $paymentGatewayRefId = $cusRes['id'];

            } else if ($gatewayType === 'stripe') {
                if (!$user_data->country_code) {
                    $cusRes = $gatewayClient->customers->create(array('name' => $user_data->name, 'email' => $user_data->email));
                } else {
                    $cusRes = $gatewayClient->customers->create(array('name' => $user_data->name, 'phone' => $user_data->country_code . $user_data->number));
                }
                $paymentGatewayRefId = $cusRes['id'];
            } elseif ($gatewayType === 'cashfree') {
                $phone = HelperController::normalizePhoneNumber($user_data->contact_no ?? $number);
                $customerRequest = new CreateCustomerRequest([
                    'customer_name' => $customer_name,
                    'customer_email' => $user_data->email,
                    'customer_phone' => $phone,
                ]);
                $customer = $gatewayClient->PGCreateCustomer($customerRequest);
                $paymentGatewayRefId = $customer[0]->getCustomerUid();
            }

            if (empty($paymentGatewayRefId)) return null;
        }

        $numberUpdate = !is_null($number) && is_null($user_data->contact_no);

        if ($cusIdUpdate || $numberUpdate) {
            if ($cusIdUpdate) {
                if ($gatewayType === 'razorpay') {
                    $user_data->razorpay_cus_id = $paymentGatewayRefId;
                } else if ($gatewayType === 'stripe') {
                    $user_data->stripe_cus_id = $paymentGatewayRefId;
                }
                $gatewayCustomerIds = $user_data->gateway_customer_id ?? [];
                $gatewayInfo = ['customer_id' => $paymentGatewayRefId];
                if (!empty($phone)) $gatewayInfo['contact_no'] = $phone;
                $gatewayCustomerIds[$gatewayType] = $gatewayInfo;
                $user_data->gateway_customer_id = $gatewayCustomerIds;
            }
            if ($numberUpdate) {
                $user_data->contact_no = $number;
            }
            $user_data->save();
        }

        return $paymentGatewayRefId;
    }
}
