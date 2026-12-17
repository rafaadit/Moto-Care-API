<?php

namespace App\Console\Commands;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CreateSuperAdmin extends Command
{
    protected $signature='motocare:create-super-admin {--email=} {--phone=}';
    protected $description='Create a super-admin account without a default password.';

    public function handle(): int
    {
        $email=strtolower(trim($this->option('email')?:($this->ask('Super Admin email')??'')));
        $phone=trim($this->option('phone')?:($this->ask('Phone number')??''));
        $password=$this->secret('Password (10–72 characters)');
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>254 || !$phone || strlen($phone)>20 || strlen($password??'')<10 || strlen($password)>72) {
            $this->error('Invalid email, phone, or password length.'); return 1;
        }
        if (User::where('email',$email)->orWhere('phone',$phone)->exists()) {
            $this->error('Email or phone already belongs to an account; refusing to elevate it.'); return 1;
        }
        DB::transaction(function() use($email,$phone,$password) {
            $this->callSilent('db:seed',['--class'=>RoleSeeder::class,'--force'=>true]);
            $u=User::create(['name'=>'Super Admin','email'=>$email,'phone'=>$phone,'password'=>$password]);
            $u->assignRole('super-admin');
        });
        $this->info('Super Admin created.'); return 0;
    }
}
