<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

#[Signature('trustindo:bootstrap-superadmin')]
#[Description('Command description')]
class BootstrapSuperAdmin extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'trustindo:bootstrap-superadmin';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create the initial TRUSTINDO AI Super Admin account';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $role = Role::query()
            ->where('slug', 'super_admin')
            ->where('is_system', true)
            ->first();

        if (! $role) {
            $this->error('Super Admin role not found. Run RbacSeeder first.');

            return self::FAILURE;
        }

        if (User::query()->exists()) {
            $this->error('Bootstrap is only allowed when no user accounts exist.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Full name'));
        $email = Str::lower(trim((string) $this->ask('Email address')));
        $password = (string) $this->secret('Password');
        $confirmation = (string) $this->secret('Confirm password');

        if (! hash_equals($password, $confirmation)) {
            $this->error('Passwords do not match.');

            return self::FAILURE;
        }

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => [
                'required',
                'string',
                Password::min(12)->mixedCase()->numbers()->symbols(),
            ],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        if (! $this->confirm('Create the initial Super Admin account?', false)) {
            $this->warn('Operation cancelled.');

            return self::SUCCESS;
        }

        $emailVerified = $this->confirm(
            'Has ownership of this email address been verified independently?',
            false
        );

        $user = DB::transaction(function () use ($name, $email, $password, $role, $emailVerified) {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
            ]);

            $user->forceFill([
                'is_active' => true,
                'email_verified_at' => $emailVerified ? now() : null,
            ])->save();

            $user->roles()->attach($role->id);

            return $user;
        });

        $this->info("Super Admin created successfully: {$user->email}");

        if (! $emailVerified) {
            $this->warn('Email verification is still required.');
        }

        return self::SUCCESS;
    }
}
