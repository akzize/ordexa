<?php

namespace App\Console\Commands;

use App\Actions\Fortify\CreateNewUser;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Workspace\Actions\EnsurePersonalWorkspace;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class CreateUser extends Command
{
    /**
     * @var string
     */
    protected $signature = 'user:create
        {--name= : Display name}
        {--email= : Sign-in email address}';

    /**
     * @var string
     */
    protected $description = 'Provision an account. Public registration is disabled.';

    public function handle(CreateNewUser $creator, EnsurePersonalWorkspace $ensureWorkspace): int
    {
        $name = $this->option('name') ?: text('Name', required: true);
        $email = $this->option('email') ?: text('Email', required: true);

        // Passwords are only ever prompted for, never accepted as options, so they stay out of shell history.
        $password = password('Password', required: true);
        $confirmation = password('Confirm password', required: true);

        try {
            $user = $creator->create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'password_confirmation' => $confirmation,
            ]);
        } catch (ValidationException $exception) {
            foreach ($exception->validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        // The owner provisions the address directly, so it counts as verified.
        $user->forceFill(['email_verified_at' => now()])->save();
        $workspace = $ensureWorkspace->handle($user);
        AuditLog::record('user.provisioned', $user, $workspace, $user);

        $this->components->info("Created user #{$user->id}.");

        return self::SUCCESS;
    }
}
