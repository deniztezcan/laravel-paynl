<?php

namespace DenizTezcan\LaravelPayNL;

use DenizTezcan\LaravelPayNL\Entities\TransactionStatus;
use InvalidArgumentException;
use PayNL\Sdk\Config\Config;
use PayNL\Sdk\Model\Customer;
use PayNL\Sdk\Model\Order;
use PayNL\Sdk\Model\Stats;
use PayNL\Sdk\Model\Pay\PayOrder;
use PayNL\Sdk\Model\Request\OrderCreateRequest;
use PayNL\Sdk\Model\Request\OrderStatusRequest;
use PayNL\Sdk\Model\Request\ServiceGetConfigRequest;

class PayNL
{
    private Config $config;

    private string $serviceId;

    private bool $testMode;

    public function __construct()
    {
        $this->config = (new Config())
            ->setUsername((string) config('paynl.tokenCode'))
            ->setPassword((string) config('paynl.apiToken'))
            ->setCaching(false);

        $this->serviceId = (string) config('paynl.serviceId');

        $this->testMode = filter_var(
            config('paynl.testMode', false),
            FILTER_VALIDATE_BOOLEAN
        );
    }

    public function setServiceId(string $serviceId): void
    {
        $this->serviceId = $serviceId;
    }

    public function getPaymentMethods(): array
    {
        $response = (new ServiceGetConfigRequest($this->serviceId))
            ->setConfig($this->config)
            ->start();

        $paymentMethods = [];

        foreach ($response->getPaymentMethods() as $method) {
            $image = $method->getImage();

            $brandId = pathinfo(
                parse_url($image ?? '', PHP_URL_PATH) ?: '',
                PATHINFO_FILENAME
            );

            $options = $method->hasOptions()
                ? $method->getOptions()
                : [];

            $banks = [];

            foreach ($options as $option) {
                $banks[] = [
                    'id' => $option['id'],
                    'name' => $option['name'],
                    'visibleName' => $option['name'],
                    'image' => $option['image'] ?? '',
                ];
            }

            $paymentMethods[$method->getId()] = [
                'id' => $method->getId(),
                'name' => $method->getName(),
                'visibleName' => $method->getName(),
                'description' => $method->getDescription(),
                'image' => $image,
                'min_amount' => $method->getMinAmount(),
                'max_amount' => $method->getMaxAmount(),
                'brand' => [
                    'id' => $brandId,
                    'name' => $method->getName(),
                    'image' => $image,
                ],
                'banks' => $banks,
                'options' => $options,
                'countries' => $method->getTargetCountries(),
            ];
        }

        return $paymentMethods;
    }

    public function minimumTransaction(
        float $amount,
        string $returnUrl
    ): array|string {
        return $this->startTransaction([
            'amount' => $amount,
            'returnUrl' => $returnUrl,
        ]);
    }

    public function transaction(
        float $amount,
        string $returnUrl,
        array $options
    ): array|string {
        $options['amount'] = $amount;
        $options['returnUrl'] = $returnUrl;

        return $this->startTransaction($options);
    }

    private function startTransaction(array $options): array
    {
        $config = clone $this->config;

        $config->setCore(
            config('paynl.core', Config::TGU1)
        );

        $request = new OrderCreateRequest();

        $request->setConfig($config);
        $request->setServiceId($this->serviceId);
        $request->setAmount((float) $options['amount']);
        $request->setReturnUrl($options['returnUrl']);
        $request->setTestMode($this->testMode);

        $this->applyOptions($request, $options);

        $transaction = $request->start();

        return [
            'transactionId' => $transaction->getOrderId(),
            'redirectUrl' => $transaction->getPaymentUrl(),
        ];
    }

    private function applyOptions(
        OrderCreateRequest $request,
        array $options
    ): void {
        $supported = [
            'amount',
            'returnUrl',
            'testmode',
            'currency',
            'description',
            'reference',
            'orderNumber',
            'exchangeUrl',
            'paymentMethod',
            'bank',
            'expireDate',
            'extra1',
            'extra2',
            'extra3',
            'object',
            'tool',
            'info',
            'ipaddress',
            'language',
            'customer',
            'order',
            'invoiceDate',
            'enduser',
        ];

        $unsupported = array_diff(
            array_keys($options),
            $supported
        );

        if (!empty($unsupported)) {
            throw new InvalidArgumentException(
                'Unsupported PAY.nl transaction options: '
                . implode(', ', $unsupported)
            );
        }

        if (isset($options['currency'])) {
            $request->setCurrency($options['currency']);
        }

        if (isset($options['description'])) {
            $request->setDescription($options['description']);
        }

        $reference = $options['reference']
            ?? $options['orderNumber']
            ?? null;

        if ($reference !== null && $reference !== '') {
            $request->setReference((string) $reference);
        }

        if (isset($options['exchangeUrl'])) {
            $request->setExchangeUrl($options['exchangeUrl']);
        }

        if (!empty($options['paymentMethod'])) {
            $request->setPaymentMethodId(
                (int) $options['paymentMethod']
            );
        }

        if (!empty($options['bank'])) {
            $request->setIssuerId($options['bank']);
        }

        if (!empty($options['expireDate'])) {
            $expireDate = $options['expireDate'];

            if (!$expireDate instanceof \DateTimeInterface) {
                $expireDate = new \DateTimeImmutable($expireDate);
            }

            $request->setExpire(
                $expireDate->format(DATE_ATOM)
            );
        }

        $stats = new Stats();

        $statsSetters = [
            'extra1' => 'setExtra1',
            'extra2' => 'setExtra2',
            'extra3' => 'setExtra3',
            'object' => 'setObject',
            'tool' => 'setTool',
            'info' => 'setInfo',
        ];

        foreach ($statsSetters as $key => $setter) {
            if (isset($options[$key])) {
                $stats->$setter((string) $options[$key]);
            }
        }

        $request->setStats($stats);

        if (
            isset($options['customer']) ||
            isset($options['enduser']) ||
            isset($options['ipaddress']) ||
            isset($options['language'])
        ) {
            $customer = $options['customer'] ?? new Customer();

            $enduser = $options['enduser'] ?? [];

            $mapping = [
                'initials' => 'setFirstName',
                'firstName' => 'setFirstName',
                'lastName' => 'setLastName',
                'phoneNumber' => 'setPhone',
                'emailAddress' => 'setEmail',
            ];

            foreach ($mapping as $key => $setter) {
                if (!empty($enduser[$key])) {
                    $customer->$setter((string) $enduser[$key]);
                }
            }

            if (isset($options['ipaddress'])) {
                $customer->setIpAddress($options['ipaddress']);
            }

            if (isset($options['language'])) {
                $customer->setLanguage($options['language']);
            }

            $request->setCustomer($customer);
        }

        if (isset($options['order']) || isset($options['invoiceDate'])) {
            $order = $options['order'] ?? new Order();

            if (isset($options['invoiceDate'])) {
                $invoiceDate = $options['invoiceDate'];

                if (!$invoiceDate instanceof \DateTimeInterface) {
                    $invoiceDate = new \DateTimeImmutable($invoiceDate);
                }

                $order->setInvoiceDate(
                    $invoiceDate->format('Y-m-d')
                );
            }

            $request->setOrder($order);
        }
    }

    public function getStatus($transactionId): TransactionStatus
    {
        $order = (new OrderStatusRequest((string) $transactionId))
            ->setConfig($this->config)
            ->start();

        return new TransactionStatus($order);
    }
}
