<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Week 14 evidence helper: issues a token that is ALREADY expired so the
 * "expired token is rejected" behaviour can be demonstrated without
 * waiting for SANCTUM_TOKEN_EXPIRATION minutes.
 *
 * The token cannot be used for anything (it is expired on creation) and
 * the command refuses to run outside local/testing environments.
 */
class IssueExpiredDemoToken extends Command
{
    protected $signature = 'security:expired-demo-token {email : A demo account email (must end in .test)}';

    protected $description = 'Issue an already-expired token for a demo account (local only, evidence helper)';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('This helper only runs in the local environment.');

            return self::FAILURE;
        }

        $email = strtolower((string) $this->argument('email'));

        if (! str_ends_with($email, '.test')) {
            $this->error('Only controlled demo accounts (*.test) may be used.');

            return self::FAILURE;
        }

        $user = User::where('email', $email)->first();

        if (! $user) {
            $this->error('No such demo account. Run the DemoSeeder first.');

            return self::FAILURE;
        }

        $token = $user->createToken('expired-demo', ['*'], now()->subMinute())->plainTextToken;

        // Printed bare so scripts can capture it. Never paste it into evidence.
        $this->line($token);

        return self::SUCCESS;
    }
}
