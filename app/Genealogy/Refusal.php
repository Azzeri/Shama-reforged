<?php

declare(strict_types=1);

namespace App\Genealogy;

/**
 * Reasons the family tree refuses a change.
 *
 * @author Mariusz Waloszczyk
 */
enum Refusal: string
{
    case OwnAncestor = 'own_ancestor';
    case ParentsFull = 'parents_full';
    case SelfMarriage = 'self_marriage';
    case AlreadyParent = 'already_parent';
    case MeExists = 'me_exists';
    case MeCannotBeDeleted = 'me_cannot_be_deleted';
    case ChooseOtherParent = 'choose_other_parent';
    case NotAPartner = 'not_a_partner';
    case NameRequired = 'name_required';
    case InvalidDate = 'invalid_date';
    case InvalidYear = 'invalid_year';
    case EndBeforeStart = 'end_before_start';

    public function message(): string
    {
        return match ($this) {
            self::OwnAncestor => __('Nobody can be their own ancestor.'),
            self::ParentsFull => __('This person already has two parents.'),
            self::SelfMarriage => __('Nobody can marry themselves.'),
            self::AlreadyParent => __('This person is already a parent here.'),
            self::MeExists => __('The tree already has its centre.'),
            self::MeCannotBeDeleted => __('You are the centre of the tree and cannot be deleted.'),
            self::ChooseOtherParent => __('Choose the other parent of the child.'),
            self::NotAPartner => __('The other parent has to be a partner of this person.'),
            self::NameRequired => __('Give the name, or mark the person as unknown.'),
            self::InvalidDate => __('Give a date as a year or a full date, e.g. 1948 or 3.05.1948.'),
            self::InvalidYear => __('Give the year as four digits, e.g. 1954.'),
            self::EndBeforeStart => __('The end cannot be before the beginning.'),
        };
    }
}
