<?php

namespace App\Console\Commands;

use App\Models\Wallet;
use App\Services\Wallets\WalletService;
use App\Support\Money;
use Illuminate\Console\Command;

class ReconcileWallets extends Command
{
    protected $signature = 'wallets:reconcile {--fix : Correct cached balances from the ledger}';

    protected $description = 'Report wallet balances that differ from their ledger and optionally fix them';

    public function handle(WalletService $wallets): int
    {
        $mismatches = 0;

        Wallet::withoutHotelScope()
            ->with('hotel')
            ->chunkById(200, function ($chunk) use ($wallets, &$mismatches): void {
                foreach ($chunk as $wallet) {
                    $result = $wallets->reconcileWallet($wallet);

                    if ($result['difference'] === 0) {
                        continue;
                    }

                    $mismatches++;

                    $this->line(sprintf(
                        'Wallet #%d (%s): ledger %s, balance %s, difference %s',
                        $wallet->id,
                        $wallet->hotel?->name ?? 'unknown hotel',
                        Money::format($result['expected']),
                        Money::format($result['actual']),
                        Money::format($result['difference']),
                    ));

                    if ($this->option('fix')) {
                        $wallets->syncBalance($wallet);
                        $this->info('  corrected');
                    }
                }
            });

        $this->info($mismatches === 0
            ? 'All wallet balances match their ledger.'
            : $mismatches.' wallet(s) '.($this->option('fix') ? 'corrected' : 'need attention').'.');

        return self::SUCCESS;
    }
}
