<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class CreateAdmin extends Command
{
    protected $signature = 'admin:create';
    protected $description = 'Crea el primer administrador desde una terminal del servidor';

    public function handle(): int
    {
        if (User::exists()) {
            $this->error('Ya existe un administrador. Ingresa con la cuenta existente.');
            return self::FAILURE;
        }

        $data = [
            'name' => trim((string) $this->ask('Nombre')),
            'email' => trim((string) $this->ask('Correo electrónico')),
            'password' => $this->secret('Contraseña (mínimo 12 caracteres)'),
            'password_confirmation' => $this->secret('Repite la contraseña'),
        ];
        $validator = Validator::make($data, [
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:12|confirmed',
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }
            return self::FAILURE;
        }

        User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);
        $this->info('Administrador creado. Ya puedes ingresar en /login.');
        return self::SUCCESS;
    }
}
