<?php

use App\Genealogy\FamilyTree;
use App\Genealogy\MarriageYears;
use App\Genealogy\OtherParent;
use App\Genealogy\PersonData;
use App\Genealogy\Refusal;
use App\Genealogy\Relation;
use App\Genealogy\RuleViolation;
use App\Genealogy\Sex;
use App\Genealogy\TreeEvents;
use App\Models\Marriage;
use App\Models\Person;
use App\Models\User;
use Livewire\Livewire;

/**
 * Tests for the Genealogy module: access, building the tree person by person and its rules.
 *
 * @author Mariusz Waloszczyk
 */
beforeEach(function () {
    app()->setLocale('pl');
    $this->user = User::factory()->create(['name' => 'Marek Nowak', 'modules' => ['genealogy']]);
    $this->actingAs($this->user);
});

function genealogyTree(): FamilyTree
{
    return app(FamilyTree::class);
}

function genealogyPerson(string $givenName, ?Sex $sex = null, string $surname = 'Nowak'): PersonData
{
    return new PersonData(givenName: $givenName, surname: $surname, sex: $sex);
}

function genealogyMe(): Person
{
    return genealogyTree()->createMe(genealogyPerson('Marek', Sex::Male));
}

function genealogyParentsOf(Person $person): array
{
    return genealogyTree()->graph()->parentsOf($person->id);
}

dataset('genealogy screens', [
    'tree' => ['genealogy.index', []],
    'people' => ['genealogy.people', []],
]);

test('a genealogy screen opens only for a user with the module', function (string $route, array $parameters) {
    $this->get(route($route, $parameters))->assertOk();

    $this->actingAs(User::factory()->create(['modules' => ['meals']]))
        ->get(route($route, $parameters))
        ->assertRedirect(route('home'));
})->with('genealogy screens');

test('the hub and the navigation show the module', function () {
    $this->get(route('home'))->assertOk()->assertSee('Genealogia')->assertSee(route('genealogy.index'));
});

test('the first visit offers to start the tree with me, named after the signed-in user', function () {
    Livewire::test('pages::genealogy.index')
        ->assertSee('Zacznij drzewo')
        ->assertSet('meGivenName', 'Marek')
        ->assertSet('meSurname', 'Nowak')
        ->set('meBirth', '1980')
        ->set('meSex', Sex::Male->value)
        ->call('createMe')
        ->assertHasNoErrors()
        ->assertSee('Marek Nowak')
        ->assertSee('ur. 1980');

    $me = Person::query()->sole();
    expect($me->is_me)->toBeTrue()->and($me->birth)->toBe('1980');

    expect(fn () => genealogyMe())->toThrow(RuleViolation::class, Refusal::MeExists->message());
});

test('the form adds a parent, a partner with wedding years, a child and a sibling', function () {
    $me = genealogyMe();
    $form = fn (Relation $relation) => Livewire::withQueryParams(['osoba' => $me->id, 'relacja' => $relation->value])
        ->test('pages::genealogy.form');

    $form(Relation::Parent)
        ->assertSee('Nowa osoba')
        ->assertSet('surname', 'Nowak')
        ->set('givenName', 'Andrzej')
        ->set('sex', Sex::Male->value)
        ->set('birth', '3.05.1948')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('genealogy.index', ['osoba' => $me->id]));
    $form(Relation::Partner)
        ->assertSet('sex', Sex::Female->value)
        ->set('givenName', 'Anna')
        ->set('maidenName', 'Zielińska')
        ->set('weddingYear', '2008')
        ->call('save')
        ->assertHasNoErrors();
    $form(Relation::Child)->set('givenName', 'Jan')->call('save')->assertHasNoErrors();
    $form(Relation::Sibling)->set('givenName', 'Piotr')->call('save')->assertHasNoErrors();

    $graph = genealogyTree()->graph();
    $id = fn (string $name) => Person::query()->where('given_name', $name)->sole()->id;

    expect(Person::query()->where('given_name', 'Andrzej')->sole()->birth)->toBe('1948-05-03')
        ->and($graph->parentsOf($me->id))->toBe([$id('Andrzej')])
        ->and($graph->partnersOf($me->id))->toBe([$id('Anna')])
        ->and(Marriage::query()->sole()->start_year)->toBe(2008)
        ->and($graph->parentsOf($id('Jan')))->toEqualCanonicalizing([$me->id, $id('Anna')])
        ->and($graph->siblingsOf($me->id))->toBe([$id('Piotr')])
        ->and($graph->parentsOf($id('Piotr')))->toBe([$id('Andrzej')]);
});

test('the form refuses a person without a name and a date that is not a date', function () {
    $me = genealogyMe();
    $form = Livewire::withQueryParams(['osoba' => $me->id, 'relacja' => Relation::Partner->value])
        ->test('pages::genealogy.form');

    $form->set('surname', '')->call('save')->assertHasErrors('form');
    $form->set('givenName', 'Anna')->set('birth', 'wiosna')->call('save')->assertHasErrors('form');

    expect(Person::query()->count())->toBe(1);
});

test('a second marriage keeps the first one and the child form asks which marriage the child is from', function () {
    $me = genealogyMe();
    $tree = genealogyTree();
    $first = $tree->add($me, Relation::Partner, genealogyPerson('Helena', Sex::Female), new MarriageYears(1936, 1951));
    $second = $tree->add($me, Relation::Partner, genealogyPerson('Zofia', Sex::Female), new MarriageYears(1954));

    $graph = $tree->graph();
    expect($graph->partnersOf($me->id))->toBe([$first->id, $second->id])
        ->and($graph->ordinalOf($graph->marriagesOf($me->id)[1], $me->id))->toBe(2);

    $form = Livewire::withQueryParams(['osoba' => $me->id, 'relacja' => Relation::Child->value])
        ->test('pages::genealogy.form')
        ->assertSee('Drugi rodzic')
        ->set('givenName', 'Andrzej');
    $form->call('save')->assertHasErrors('form');
    $form->set('otherParent', (string) $first->id)->call('save')->assertHasNoErrors();

    $child = Person::query()->where('given_name', 'Andrzej')->sole();
    expect(genealogyParentsOf($child))->toEqualCanonicalizing([$me->id, $first->id]);

    $alone = $tree->add($me, Relation::Child, genealogyPerson('Ewa'), otherParent: OtherParent::none());
    expect(genealogyParentsOf($alone))->toBe([$me->id]);

    Livewire::withQueryParams(['osoba' => $me->id, 'relacja' => Relation::Partner->value])
        ->test('pages::genealogy.form')
        ->assertSee('To będzie 3. małżeństwo tej osoby');
});

test('a sibling of a person without parents comes with an unknown parent that can be filled in later', function () {
    $me = genealogyMe();
    $sibling = genealogyTree()->add($me, Relation::Sibling, genealogyPerson('Piotr', Sex::Male));

    $placeholder = Person::query()->where('is_unknown', true)->sole();
    expect(genealogyParentsOf($me))->toBe([$placeholder->id])
        ->and(genealogyParentsOf($sibling))->toBe([$placeholder->id]);

    Livewire::test('pages::genealogy.index')->assertSee('Nieznany rodzic')->assertSee('Piotr Nowak');

    Livewire::test('pages::genealogy.form', ['person' => $placeholder])
        ->assertSee('Uzupełnij osobę')
        ->set('givenName', 'Barbara')
        ->set('surname', 'Nowak')
        ->set('sex', Sex::Female->value)
        ->call('save')
        ->assertHasNoErrors();

    expect($placeholder->fresh()->is_unknown)->toBeFalse()
        ->and($placeholder->fresh()->fullName())->toBe('Barbara Nowak');
});

test('an unknown parent can be added on purpose', function () {
    $me = genealogyMe();

    Livewire::withQueryParams(['osoba' => $me->id, 'relacja' => Relation::Parent->value])
        ->test('pages::genealogy.form')
        ->set('surname', '')
        ->set('isUnknown', true)
        ->set('sex', Sex::Female->value)
        ->call('save')
        ->assertHasNoErrors();

    expect(Person::query()->where('is_unknown', true)->sole()->sex)->toBe(Sex::Female);
    Livewire::test('pages::genealogy.index')->assertSee('Nieznana matka');
});

test('nobody becomes their own ancestor, gets a third parent or marries themselves', function () {
    $me = genealogyMe();
    $tree = genealogyTree();
    $father = $tree->add($me, Relation::Parent, genealogyPerson('Andrzej', Sex::Male));
    $mother = $tree->add($me, Relation::Parent, genealogyPerson('Barbara', Sex::Female));
    $grandfather = $tree->add($father, Relation::Parent, genealogyPerson('Stanisław', Sex::Male));
    $child = $tree->add($me, Relation::Child, genealogyPerson('Jan', Sex::Male));

    expect(fn () => $tree->linkParent($grandfather, $child))
        ->toThrow(RuleViolation::class, Refusal::OwnAncestor->message())
        ->and(fn () => $tree->linkParent($me, $me))
        ->toThrow(RuleViolation::class, Refusal::OwnAncestor->message())
        ->and(fn () => $tree->add($me, Relation::Parent, genealogyPerson('Trzeci')))
        ->toThrow(RuleViolation::class, Refusal::ParentsFull->message())
        ->and(fn () => $tree->marry($mother, $mother, new MarriageYears))
        ->toThrow(RuleViolation::class, Refusal::SelfMarriage->message())
        ->and(Person::query()->where('given_name', 'Trzeci')->exists())->toBeFalse()
        ->and($tree->graph()->marriagesOf($father->id)[0]->partnerOf($father->id))->toBe($mother->id)
        ->and(Marriage::query()->count())->toBe(1);

    Livewire::withQueryParams(['osoba' => $me->id, 'relacja' => Relation::Parent->value])
        ->test('pages::genealogy.form')
        ->assertSet('relation', Relation::Partner->value);
});

test('the person card shows the nearest family and saves the notes', function () {
    $me = genealogyMe();
    $tree = genealogyTree();
    $father = $tree->add($me, Relation::Parent, genealogyPerson('Andrzej', Sex::Male));
    $tree->add($father, Relation::Partner, genealogyPerson('Barbara', Sex::Female), new MarriageYears(1973));

    $this->get(route('genealogy.person', $father))->assertOk()->assertSee('Andrzej Nowak');

    Livewire::test('genealogy.person-card', ['personId' => $father->id])
        ->assertSeeInOrder(['Andrzej Nowak', 'Notatki', 'Małżeństwa', 'Barbara Nowak'])
        ->assertSeeInOrder(['1. małżeństwo', 'od 1973'])
        ->assertSeeInOrder(['Najbliżsi', 'Rodzice', 'Nieznani', 'Syn', 'Marek Nowak'])
        ->set('notes', 'Inżynier budowy mostów.')
        ->call('saveNotes')
        ->assertSee('Notatki zapisane.');

    expect($father->fresh()->notes)->toBe('Inżynier budowy mostów.');
});

test('the tree keeps the chosen person in the address and comes back to me', function () {
    $me = genealogyMe();
    $father = genealogyTree()->add($me, Relation::Parent, genealogyPerson('Andrzej', Sex::Male));

    Livewire::withQueryParams(['osoba' => $father->id])
        ->test('pages::genealogy.index')
        ->assertSet('personId', $father->id)
        ->assertSeeInOrder(['Andrzej Nowak', 'ojciec', 'Karta'])
        ->call('backToMe')
        ->assertSet('personId', $me->id)
        ->assertDispatched(TreeEvents::CENTRE, id: $me->id);

    Livewire::test('pages::genealogy.people')
        ->assertSeeInOrder(['Nowak Andrzej', 'Nowak Marek'])
        ->set('search', 'andrz')
        ->assertSee('Nowak Andrzej')
        ->assertDontSee('Nowak Marek');
});

test('I cannot be deleted; deleting a person who connects others keeps the others', function () {
    $me = genealogyMe();
    $tree = genealogyTree();
    $father = $tree->add($me, Relation::Parent, genealogyPerson('Andrzej', Sex::Male));
    $grandfather = $tree->add($father, Relation::Parent, genealogyPerson('Stanisław', Sex::Male));
    $wife = $tree->add($me, Relation::Partner, genealogyPerson('Anna', Sex::Female));

    expect(fn () => $tree->delete($me))->toThrow(RuleViolation::class, Refusal::MeCannotBeDeleted->message())
        ->and($tree->connectsOthers($father))->toBeTrue()
        ->and($tree->connectsOthers($wife))->toBeFalse();

    Livewire::test('genealogy.person-card', ['personId' => $father->id, 'panel' => true])
        ->assertSee('łączy inne osoby w drzewie')
        ->call('delete')
        ->assertDispatched(TreeEvents::CHANGED);

    expect(Person::query()->pluck('id')->all())->toEqualCanonicalizing([$me->id, $grandfather->id, $wife->id])
        ->and(genealogyParentsOf($me))->toBe([])
        ->and(DB::table(Person::PARENT_LINKS_TABLE)->count())->toBe(0);

    Livewire::test('pages::genealogy.index')->assertOk()->assertSee('Stanisław Nowak');
});

test('deleting the last sibling takes the unknown parent that only joined them', function () {
    $me = genealogyMe();
    $tree = genealogyTree();
    $sibling = $tree->add($me, Relation::Sibling, genealogyPerson('Piotr', Sex::Male));

    $tree->delete($sibling);
    expect(Person::query()->where('is_unknown', true)->count())->toBe(1);

    $tree->delete(Person::query()->where('is_unknown', true)->sole());
    expect(Person::query()->sole()->id)->toBe($me->id);
});
