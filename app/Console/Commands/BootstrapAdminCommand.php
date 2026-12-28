<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

/**
 * The local admin of a counter.
 *
 * A counter that has not reached its master yet has nobody to sign in as:
 * the staff of the shop live on the master, and the counter only gets them when it
 * pulls. Until then the local admin is the way in - a row of its own, with an
 * id the master will never hand out, that the replication never touches.
 *
 * The command is idempotent: running it again does not touch the password of
 * a local admin that is already there.
 */
class BootstrapAdminCommand extends Command
{
    protected $signature = 'pos:bootstrap-admin
                            {--name=Local Admin : The name of the local admin}
                            {--password=admin123 : The password of the local admin}
                            {--force : Change the password of an admin that is already there}';

    protected $description = 'Give this installation a local admin, for a counter that has not reached its master yet';

    public function handle(): int
    {
        $existing = DB::table('users')->where('id', User::LOCAL_ADMIN_ID)->first();

        if ($existing && ! $this->option('force')) {
            $this->info('The local admin is already there ('.$existing->user_name.') - nothing to do.');

            return self::SUCCESS;
        }

        $name = (string) $this->option('name');
        $userName = 'local-admin';
        $email = 'local-admin@localhost';

        DB::table('users')->updateOrInsert(
            ['id' => User::LOCAL_ADMIN_ID],
            [
                'user_name' => $userName,
                'name' => $name,
                'email' => $email,
                'user_role' => 'admin',
                // The row is this counter's own - the replication never
                // overwrites it.
                'source' => 'local',
                'password' => Hash::make((string) $this->option('password')),
                'is_active' => true,
                'store_id' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        // The role has to exist for the admin to have any permissions. The
        // roles come down with the first pull, but the local admin may be
        // used before that - so it gets the full set of rights of the shop.
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);

        $user = User::find(User::LOCAL_ADMIN_ID);

        if ($user) {
            $user->syncRoles([$role]);
        }

        $this->info('The local admin is ready.');
        $this->table(['Name', 'Sign in with', 'Password'], [
            [$name, $userName, (string) $this->option('password')],
        ]);

        return self::SUCCESS;
    }
}
