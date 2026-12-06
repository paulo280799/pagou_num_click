<?php

namespace App\Filament\Pages\Auth;

use App\Models\Account;
use App\Models\User;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;

class Register extends \Filament\Auth\Pages\Register
{
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Wizard::make([
                    Step::make('Seus dados')->schema([
                        $this->getNameFormComponent(),
                        $this->getEmailFormComponent(),
                        $this->getPasswordFormComponent(),
                        $this->getPasswordConfirmationFormComponent(),
                    ]),
                    Step::make('Empresa')->schema([
                        TextInput::make('company_name')
                            ->label('Nome da empresa')
                            ->required(),
                    ]),
                ]),
            ]);
    }

    public function handleRegistration(array $data): User
    {
        $account = Account::create([
            'name' => $data['company_name'],
        ]);

        return User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'account_id' => $account->id,
        ]);
    }
}
