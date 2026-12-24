<?php

namespace App\Console\Commands;

use App\Models\Customer;
use Illuminate\Console\Command;

class EnsureGeneralPublicCustomer extends Command
{
    protected $signature = 'clientes:publico-general';

    protected $description = 'Crea o actualiza el cliente Público en general para ventas de mostrador';

    public function handle(): int
    {
        $customer = Customer::generalPublic(refresh: true);
        $this->info('Cliente '.($customer->wasRecentlyCreated ? 'creado' : 'actualizado').': ID '.$customer->id.'.');

        return self::SUCCESS;
    }
}
