<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\OwnerOnly;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;

/**
 * An owner page that is one form with a Save button: club details, booking
 * rules, opening hours.
 */
abstract class SettingsPage extends Page
{
    use OwnerOnly;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    protected static string|\UnitEnum|null $navigationGroup = 'Club';

    /**
     * @return array<int, mixed>
     */
    abstract protected function fields(): array;

    /**
     * @return array<string, mixed>
     */
    abstract protected function load(): array;

    /**
     * @param  array<string, mixed>  $data
     */
    abstract protected function store(array $data): void;

    /**
     * Shown above the form.
     *
     * @return array<int, mixed>
     */
    protected function above(): array
    {
        return [];
    }

    /**
     * Shown below the form, after a save.
     *
     * @return array<int, mixed>
     */
    protected function below(): array
    {
        return [];
    }

    public function mount(): void
    {
        $this->form->fill($this->load());
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components($this->fields())->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            ...$this->above(),
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Save')->submit('save')])]),
            ...$this->below(),
        ]);
    }

    public function save(): void
    {
        $this->store($this->form->getState());

        Notification::make()->success()->title('Saved')->send();
    }
}
