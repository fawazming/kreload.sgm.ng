<?php
declare(strict_types=1);

namespace App\Services\Provider;

interface ServiceProviderInterface
{
    public function testConnection(): ProviderResult;

    public function getDataPlans(?string $network = null): ProviderResult;

    public function purchaseData(array $payload): ProviderResult;

    public function getTransactionStatus(string $reference): ProviderResult;

    public function getWalletSummary(): ProviderResult;
}
