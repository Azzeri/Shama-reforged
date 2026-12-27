<?php

use App\Models\Person;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

new #[Layout('layouts::app')] class extends Component {
    #[Locked]
    public int $personId;

    public string $name = '';

    public function mount(Person $person): void
    {
        $this->personId = $person->id;
        $this->name = $person->fullName();
    }

    public function render()
    {
        return $this->view()->title($this->name);
    }
}; ?>

<section class="w-full lg:max-w-[560px]">
    <livewire:genealogy.person-card :person-id="$personId" />
</section>
