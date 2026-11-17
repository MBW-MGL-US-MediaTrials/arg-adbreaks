<?php

namespace App;

/**
 * The research team's final approved Content list. These are the only Content identifiers the survey API accepts.
 */
enum ApprovedContent: string
{
    case LoveIsBlind = 'love_is_blind';
    case TheUltimatum = 'the_ultimatum';
    case HisAndHers = 'his_and_hers';
    case MissingYou = 'missing_you';
    case Bridgerton = 'bridgerton';
    case GinnyAndGeorgia = 'ginny_and_georgia';
    case MyLifeWithTheWalterBoys = 'my_life_with_the_walter_boys';
    case VirginRiver = 'virgin_river';
    case IWillFindYou = 'i_will_find_you';
    case FoolMeOnce = 'fool_me_once';

    /**
     * The title the research team uses, without season or episode.
     */
    public function title(): string
    {
        return match ($this) {
            self::LoveIsBlind => 'Love Is Blind',
            self::TheUltimatum => 'The Ultimatum',
            self::HisAndHers => 'His & Hers',
            self::MissingYou => 'Missing You',
            self::Bridgerton => 'Bridgerton',
            self::GinnyAndGeorgia => 'Ginny & Georgia',
            self::MyLifeWithTheWalterBoys => 'My Life with the Walter Boys',
            self::VirginRiver => 'Virgin River',
            self::IWillFindYou => 'I Will Find You',
            self::FoolMeOnce => 'Fool Me Once',
        };
    }
}
