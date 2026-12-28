<?php

use App\Genealogy\FamilyTree;
use App\Genealogy\Layout\LineStyle;
use App\Genealogy\Layout\TreeLayout;
use App\Genealogy\MarriageStatus;
use App\Genealogy\MarriageYears;
use App\Genealogy\OtherParent;
use App\Genealogy\ParentSlots;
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

    Livewire::test('pages::genealogy.index')
        ->assertSeeHtml(e(route('genealogy.edit', ['person' => $placeholder->id, 'plec' => Sex::Male->value])))
        ->assertSee('Piotr Nowak');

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
        ->assertSeeInOrder(['Najbliżsi', 'Ojciec', 'nieznany', 'Matka', 'nieznana', 'Syn', 'Marek Nowak'])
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

function genealogySlots(Person $person): ParentSlots
{
    return ParentSlots::of(genealogyTree()->graph(), genealogyTree()->people(), $person->id);
}

test('the father and mother shortcuts are offered only while their place is free', function () {
    $me = genealogyMe();
    $tree = genealogyTree();
    $card = fn () => Livewire::test('genealogy.person-card', ['personId' => $me->id, 'panel' => true]);
    $father = route('genealogy.create', ['osoba' => $me->id, 'relacja' => 'parent', 'plec' => Sex::Male->value]);
    $mother = route('genealogy.create', ['osoba' => $me->id, 'relacja' => 'parent', 'plec' => Sex::Female->value]);

    $card()->assertSeeHtml(e($father))->assertSeeHtml(e($mother));
    Livewire::test('pages::genealogy.index')->assertSeeHtml(e($father))->assertSeeHtml(e($mother));

    $tree->add($me, Relation::Parent, genealogyPerson('Andrzej', Sex::Male));
    $card()->assertDontSeeHtml(e($father))->assertSeeHtml(e($mother));
    Livewire::test('pages::genealogy.index')->assertDontSeeHtml(e($father))->assertSeeHtml(e($mother));

    $tree->add($me, Relation::Parent, genealogyPerson('Barbara', Sex::Female));
    $card()->assertDontSeeHtml(e($father))->assertDontSeeHtml(e($mother))->assertDontSee('nieznana');
    expect(genealogySlots($me)->free())->toBe([]);
});

test('a parent whose sex is not known leaves both shortcuts', function () {
    $me = genealogyMe();
    genealogyTree()->add($me, Relation::Parent, genealogyPerson('Rodzic'));

    $slots = genealogySlots($me);
    expect($slots->father?->placeholderId)->toBeNull()
        ->and($slots->mother?->placeholderId)->toBeNull()
        ->and($slots->free())->toHaveCount(2);
});

test('a shortcut opens the form with the sex and the family surname set', function (Sex $sex) {
    $me = genealogyMe();

    Livewire::withQueryParams(['osoba' => $me->id, 'relacja' => Relation::Parent->value, 'plec' => $sex->value])
        ->test('pages::genealogy.form')
        ->assertSet('relation', Relation::Parent->value)
        ->assertSet('sex', $sex->value)
        ->assertSet('surname', 'Nowak')
        ->set('givenName', 'Rodzic')
        ->call('save')
        ->assertHasNoErrors();

    expect(Person::query()->where('given_name', 'Rodzic')->sole()->sex)->toBe($sex)
        ->and(genealogySlots($me)->free())->toHaveCount(1);
})->with([Sex::Male, Sex::Female]);

test('a shortcut fills an unknown parent in instead of adding a third one', function () {
    $me = genealogyMe();
    genealogyTree()->add($me, Relation::Sibling, genealogyPerson('Piotr', Sex::Male));
    $placeholder = Person::query()->where('is_unknown', true)->sole();

    $slots = genealogySlots($me);
    $fill = route('genealogy.edit', ['person' => $placeholder->id, 'plec' => Sex::Female->value]);
    expect($slots->father->placeholderId)->toBe($placeholder->id)
        ->and($slots->mother->url())->toBe($fill);

    Livewire::test('genealogy.person-card', ['personId' => $me->id, 'panel' => true])
        ->assertSeeHtml(e($fill))
        ->assertSeeInOrder(['Matka', 'nieznana', 'Uzupełnij']);
    Livewire::test('pages::genealogy.index')->assertSeeHtml(e($fill));

    Livewire::withQueryParams(['plec' => Sex::Female->value])
        ->test('pages::genealogy.form', ['person' => $placeholder])
        ->assertSee('Uzupełnij osobę')
        ->assertSet('sex', Sex::Female->value)
        ->assertSet('surname', 'Nowak')
        ->set('givenName', 'Barbara')
        ->call('save')
        ->assertHasNoErrors();

    $slots = genealogySlots($me);
    expect(Person::query()->count())->toBe(3)
        ->and($placeholder->fresh()->is_unknown)->toBeFalse()
        ->and($placeholder->fresh()->sex)->toBe(Sex::Female)
        ->and($slots->mother)->toBeNull()
        ->and($slots->father->placeholderId)->toBeNull();
});

test('the person card changes the data in place and refuses what the form refuses', function () {
    $me = genealogyMe();
    $mother = genealogyTree()->add($me, Relation::Parent, genealogyPerson('Barbara', Sex::Female));
    genealogyTree()->saveNotes($mother, 'Nauczycielka.');

    $card = Livewire::test('genealogy.person-card', ['personId' => $mother->id, 'panel' => true])
        ->assertSet('editing', false)
        ->call('edit')
        ->assertSet('editing', true)
        ->assertSet('givenName', 'Barbara')
        ->assertSet('sex', Sex::Female->value);

    $mother->update(['birth' => '1952-05-03']);
    $card->call('edit')->assertSet('birth', '3.05.1952');

    $card->set('birth', 'wiosna')->call('save')->assertHasErrors('form')->assertSet('editing', true);
    $card->set('birth', '1952')->set('death', '1950')->call('save')->assertHasErrors('form');
    $card->set('death', '')->set('givenName', '')->set('surname', '')->call('save')->assertHasErrors('form');

    $card->set('givenName', 'Barbara Maria')
        ->set('surname', 'Nowak')
        ->set('maidenName', 'Kowalska')
        ->set('birth', '3.05.1952')
        ->set('place', 'Tarnów')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('editing', false)
        ->assertDispatched(TreeEvents::CHANGED)
        ->assertSee('Barbara Maria Nowak')
        ->assertSee('z d. Kowalska');

    $saved = $mother->fresh();
    expect($saved->birth)->toBe('1952-05-03')
        ->and($saved->place)->toBe('Tarnów')
        ->and($saved->notes)->toBe('Nauczycielka.');

    $card->call('edit')->set('givenName', 'Ktoś inny')->call('cancel')->assertSet('editing', false);
    expect($mother->fresh()->given_name)->toBe('Barbara Maria');
});

test('the person card saves the years and the kind of a marriage in place', function () {
    $me = genealogyMe();
    $tree = genealogyTree();
    $wife = $tree->add($me, Relation::Partner, genealogyPerson('Anna', Sex::Female));
    $stranger = $tree->add($wife, Relation::Parent, genealogyPerson('Jan', Sex::Male));
    $tree->add($stranger, Relation::Partner, genealogyPerson('Ewa', Sex::Female));
    $marriage = Marriage::query()->where(Marriage::PERSON_B_COLUMN, $wife->id)->sole();
    $other = Marriage::query()->where(Marriage::PERSON_A_COLUMN, $stranger->id)->sole();

    $card = Livewire::test('genealogy.person-card', ['personId' => $me->id, 'panel' => true])
        ->assertSee('1. małżeństwo')
        ->set("years.{$marriage->id}.start", '2008')
        ->call('saveYears', $marriage->id)
        ->assertHasNoErrors()
        ->assertDispatched(TreeEvents::CHANGED)
        ->assertSee('od 2008');
    expect($marriage->fresh()->start_year)->toBe(2008);

    $card->set("years.{$marriage->id}.start", 'dawno')->call('saveYears', $marriage->id)
        ->assertHasErrors("years.{$marriage->id}");
    expect($marriage->fresh()->start_year)->toBe(2008);

    $card->set("years.{$marriage->id}.start", '2008')
        ->call('setStatus', $marriage->id, MarriageStatus::Divorced->value)
        ->set("years.{$marriage->id}.end", '2015')
        ->call('saveYears', $marriage->id)
        ->assertHasNoErrors()
        ->assertSee('Była żona')
        ->assertSee('2008–2015');
    expect($marriage->fresh()->status)->toBe(MarriageStatus::Divorced)
        ->and($marriage->fresh()->end_year)->toBe(2015);

    $card->set("years.{$other->id}.start", '1970')->call('saveYears', $other->id)
        ->call('setStatus', $other->id, MarriageStatus::Divorced->value);
    expect($other->fresh()->start_year)->toBeNull()
        ->and($other->fresh()->status)->toBe(MarriageStatus::Married);
});

test('a couple says whether it is a marriage, a divorce or partners, in words and in the drawing', function () {
    $me = genealogyMe();
    $tree = genealogyTree();
    $ex = $tree->add($me, Relation::Partner, genealogyPerson('Anna', Sex::Female), new MarriageYears(1998, 2010));
    $child = $tree->add(
        $me,
        Relation::Child,
        genealogyPerson('Jan', Sex::Male),
        otherParent: OtherParent::partner($ex->id),
    );
    $tree->changeStatus(Marriage::query()->sole(), MarriageStatus::Divorced);

    Livewire::withQueryParams(['osoba' => $me->id, 'relacja' => Relation::Partner->value])
        ->test('pages::genealogy.form')
        ->assertSee('Rodzaj związku')
        ->set('givenName', 'Ewa')
        ->set('marriageStatus', MarriageStatus::Partners->value)
        ->set('weddingYear', '2012')
        ->call('save')
        ->assertHasNoErrors();
    $partner = Person::query()->where('given_name', 'Ewa')->sole();

    expect(Marriage::query()->where(Marriage::PERSON_B_COLUMN, $partner->id)->sole()->status)
        ->toBe(MarriageStatus::Partners)
        ->and(MarriageStatus::Divorced->role(Sex::Male))->toBe('Były mąż')
        ->and(MarriageStatus::Divorced->years(null, 2010))->toBe('rozwód 2010')
        ->and(genealogyParentsOf($child))->toEqualCanonicalizing([$me->id, $ex->id]);

    Livewire::test('genealogy.person-card', ['personId' => $me->id])
        ->assertSeeInOrder(['Anna Nowak', 'Była żona', '1998–2010', '1 dziecko'])
        ->assertSeeInOrder(['Ewa Nowak', 'Partnerka', 'od 2012']);
    Livewire::withQueryParams(['osoba' => $ex->id])
        ->test('pages::genealogy.index')
        ->assertSeeInOrder(['Anna Nowak', 'była żona', 'Karta'])
        ->assertSeeHtml('data-line="dashed"')
        ->assertSeeHtml('data-line="dotted"')
        ->assertSeeHtml('data-break');

    $drawing = app(TreeLayout::class)->arrange($tree->graph(), $me->id);
    $styles = array_count_values(array_map(fn ($line) => $line->style->value, $drawing->lines));
    expect($styles[LineStyle::Dashed->value])->toBe(1)
        ->and($styles[LineStyle::Dotted->value])->toBe(1)
        ->and($drawing->breaks)->toHaveCount(1)
        ->and($drawing->people[$child->id]->y)->toBeGreaterThan($drawing->people[$me->id]->y);

    $first = Marriage::query()->where(Marriage::PERSON_B_COLUMN, $ex->id)->sole();
    Livewire::test('pages::genealogy.form', ['person' => $me])
        ->set("marriages.{$first->id}.status", MarriageStatus::Married->value)
        ->call('save')
        ->assertHasNoErrors();
    expect($first->fresh()->status)->toBe(MarriageStatus::Married);
});
