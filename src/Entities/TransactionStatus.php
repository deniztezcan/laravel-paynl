<?php

namespace DenizTezcan\LaravelPayNL\Entities;

use PayNL\Sdk\Model\Pay\PayOrder;

class TransactionStatus
{
    public function __construct(
        private PayOrder $order
    ) {}

    public function isCanceled(): bool
    {
        return $this->order->isCancelled();
    }

    public function getStateName(): string
    {
        return $this->order->getStatusName();
    }

    public function getTransactionId(): string
    {
        return $this->order->getOrderId();
    }

    public function __call(string $method, array $arguments)
    {
        return $this->order->$method(...$arguments);
    }
}