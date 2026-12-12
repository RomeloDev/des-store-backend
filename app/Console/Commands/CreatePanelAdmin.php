<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreatePanelAdmin extends Command
{
    protected $signature = 'panel:create-admin';

    protected $description = 'Create a panel administrator account';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $input = [
            'name' => trim((string) $this->ask('Full name')),
            'email' => strtolower(trim((string) $this->ask('Email address'))),
            'password' => $this->secret('Password'),
            'password_confirmation' => $this->secret('Confirm password'),
        ];

        $validator = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $admin = new User();
        $admin->name = $input['name'];
        $admin->email = $input['email'];
        $admin->password = $input['password'];
        $admin->role = 'admin';
        $admin->save();

        $this->info("Panel administrator created for {$admin->email}");

        return self::SUCCESS;
    }
}
