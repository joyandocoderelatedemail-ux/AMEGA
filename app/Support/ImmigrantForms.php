<?php

namespace App\Support;

/**
 * The questions on AMEGA's Immigrant application forms (Drive > APPLICATION FORM): the US fiancé(e) form, the US petition
 * form (spouse and family), the UK settlement form, and the Australia partner and citizenship by descent forms. The same
 * shape as VisaWorksheetSpecs, printed on the same layout. The applicant's name, birth date, sex, nationality and passport
 * number come from the applicant record, so they are not asked again.
 *
 * A "handwritten" question (a Social Security or National Insurance number) prints as a blank line only: it is never
 * typed in or stored. A "long" one takes paragraphs.
 */
class ImmigrantForms
{
    private const SEX = ['male' => 'Male', 'female' => 'Female'];

    private const RACE = ['white' => 'White', 'asian' => 'Asian', 'black' => 'Black or African American', 'native' => 'American Indian or Alaska Native', 'pacific' => 'Native Hawaiian or Other Pacific Islander'];

    private const EYES = ['black' => 'Black', 'maroon' => 'Maroon', 'green' => 'Green', 'brown' => 'Brown', 'gray' => 'Gray', 'blue' => 'Blue', 'pink' => 'Pink', 'hazel' => 'Hazel', 'other' => 'Other'];

    private const HAIR = ['bald' => 'Bald', 'black' => 'Black', 'blond' => 'Blond', 'brown' => 'Brown', 'gray' => 'Gray', 'red' => 'Red', 'sandy' => 'Sandy', 'white' => 'White', 'other' => 'Other'];

    /**
     * @return array<string, list<array{0: string, 1: string, 2: string, 3?: array<string, string>}>>
     */
    public static function sections(string $form): array
    {
        return match ($form) {
            'us_fiance' => self::usFiance(),
            'us_petition' => self::usPetition(),
            'uk_settlement' => self::ukSettlement(),
            'au_partner' => self::auPartner(),
            'au_citizenship' => self::auCitizenship(),
            default => [],
        };
    }

    /**
     * The petitioner's or sponsor's name as the form asks it, from the full name on the file: the last word is the surname.
     *
     * @return array<string, string>
     */
    public static function petitionerName(string $form, ?string $name): array
    {
        $parts = preg_split('/\s+/', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $prefix = ['us_fiance' => 'pet', 'us_petition' => 'pet', 'uk_settlement' => 'spon', 'au_partner' => 'spon'][$form] ?? null;
        if ($prefix === null || $parts === []) {
            return [];
        }
        $family = array_pop($parts);

        return array_filter(["{$prefix}_family" => $family, "{$prefix}_given" => implode(' ', $parts)]);
    }

    private static function usFiance(): array
    {
        $civil = VisaWorksheets::CIVIL_STATUSES;

        return [
            'Petitioner' => [
                ...self::name('pet'),
                ['pet_dob', 'Date of birth', 'date'], ['pet_civil', 'Marital status', 'select', $civil], ['pet_ssn', 'U.S. Social Security Number', 'handwritten'],
                ['pet_birth_city', 'City / town / village of birth', 'text'], ['pet_birth_province', 'Province or state of birth', 'text'],
            ],
            'Petitioner: mailing address' => self::address('pet_mail', 'State', 'ZIP code'),
            'Petitioner: address history' => [...self::stay('pet_addr1', 'Address 1', 'State', 'ZIP code'), ...self::stay('pet_addr2', 'Address 2', 'State', 'ZIP code')],
            'Petitioner: employment history' => [...self::job('pet_job1', 'Employer 1', 'State', 'ZIP code'), ...self::job('pet_job2', 'Employer 2', 'State', 'ZIP code')],
            'Petitioner: parents' => [...self::parent('pet_father', 'Father', true), ...self::parent('pet_mother', 'Mother', true)],
            'Petitioner: previous marriage' => [['pet_married_before', 'Ever been previously married?', 'yesno'], ['pet_ex_ended', 'Date marriage ended', 'date'], ...self::name('pet_ex', 'Previous spouse')],
            'Petitioner: citizenship and the petition' => [
                ['pet_citizen_through', 'U.S. citizen through', 'select', ['birth' => 'Birth in the United States', 'naturalization' => 'Naturalization', 'parents' => 'U.S. citizen parents']],
                ['pet_certificate', 'Have you obtained a Certificate of Naturalization or Certificate of Citizenship in your own name?', 'yesno'],
                ['pet_filed_before', 'Have you ever filed Form I-129F for any other beneficiary?', 'yesno'],
                ['pet_related', 'Is your fiancé(e) related to you?', 'yesno'],
                ['pet_met', 'Have you and your fiancé(e) met in person during the two years immediately before filing this petition?', 'yesno'],
                ['pet_meeting_details', 'Describe the circumstances of your in-person meeting', 'long'],
            ],
            'Petitioner: biographic information' => self::biographic(),
            'Petitioner: contact information' => self::contact('pet'),
            'Beneficiary (the applicant)' => [
                ['place_of_birth', 'Place of birth', 'text'], ['civil_status', 'Marital status', 'select', $civil], ['ben_ssn', 'U.S. Social Security Number, if any', 'handwritten'],
            ],
            'Beneficiary: address history' => [...self::stay('ben_addr1', 'Address 1', 'Province', 'Postal code'), ...self::stay('ben_addr2', 'Address 2', 'Province', 'Postal code')],
            'Beneficiary: employment history' => [...self::job('ben_job1', 'Employer 1', 'Province', 'Postal code'), ...self::job('ben_job2', 'Employer 2', 'Province', 'Postal code')],
            'Beneficiary: parents' => [...self::parent('ben_father', 'Father', true), ...self::parent('ben_mother', 'Mother', true)],
            'Beneficiary: previous marriage' => [['ben_married_before', 'Ever been previously married?', 'yesno'], ['ben_ex_ended', 'Date marriage ended', 'date'], ...self::name('ben_ex', 'Previous spouse')],
            'Beneficiary: children' => [...self::child('ben_child1', 'Child 1'), ...self::child('ben_child2', 'Child 2')],
            'Address in the U.S. where the beneficiary intends to live' => [...self::address('ben_us', 'State', 'ZIP code'), ['ben_us_phone', 'Telephone number', 'text']],
        ];
    }

    private static function usPetition(): array
    {
        $civil = VisaWorksheets::CIVIL_STATUSES;
        $marital = fn (string $p): array => [
            ["{$p}_times_married", 'How many times married?', 'text'], ["{$p}_marital_now", 'Current marital status', 'select', $civil], ["{$p}_married_on", 'Date of current marriage', 'date'],
            ["{$p}_married_city", 'Current marriage: city or town', 'text'], ["{$p}_married_state", 'Current marriage: state', 'text'], ["{$p}_married_country", 'Current marriage: country', 'text'],
        ];

        return [
            'Petitioner' => [
                ...self::name('pet'),
                ['pet_dob', 'Date of birth', 'date'], ['pet_civil', 'Marital status', 'select', $civil], ['pet_ssn', 'U.S. Social Security Number', 'handwritten'],
                ['pet_birth_city', 'City / town / village of birth', 'text'], ['pet_birth_province', 'Province or state of birth', 'text'],
            ],
            'Petitioner: mailing address' => self::address('pet_mail', 'State', 'ZIP code'),
            'Petitioner: address history' => [...self::stay('pet_addr1', 'Previous address 1', 'State', 'ZIP code'), ...self::stay('pet_addr2', 'Previous address 2', 'State', 'ZIP code')],
            'Petitioner: marital information' => [
                ...$marital('pet'),
                ...self::name('pet_ex1', 'Spouse 1'), ['pet_ex1_ended', 'Spouse 1: date marriage ended', 'date'],
                ...self::name('pet_ex2', 'Spouse 2'), ['pet_ex2_ended', 'Spouse 2: date marriage ended', 'date'],
            ],
            'Petitioner: parents' => [...self::parent('pet_father', 'Father', false), ...self::parent('pet_mother', 'Mother', false)],
            'Petitioner: biographic information' => self::biographic(),
            'Petitioner: employment history' => [...self::job('pet_job1', 'Employer 1', 'State', 'ZIP code'), ...self::job('pet_job2', 'Employer 2', 'State', 'ZIP code')],
            'Petitioner: contact information' => self::contact('pet'),
            'Beneficiary (the applicant)' => [
                ['place_of_birth', 'Place of birth', 'text'], ['civil_status', 'Marital status', 'select', $civil], ['ben_ssn', 'U.S. Social Security Number, if any', 'handwritten'],
            ],
            'Beneficiary: address history' => [...self::stay('ben_addr1', 'Current address', 'Province', 'Postal code'), ...self::stay('ben_addr2', 'Since age 18', 'Province', 'Postal code')],
            'Address in the U.S. where the beneficiary intends to live' => [...self::address('ben_us', 'State', 'ZIP code'), ['ben_us_phone', 'Contact number', 'text'], ['ben_us_email', 'Email address', 'text']],
            'Beneficiary: marital information' => [
                ...$marital('ben'),
                ...self::name('ben_spouse', 'Current spouse'), ['ben_spouse_dob', 'Current spouse: birthday', 'date'], ['ben_spouse_from', 'Current spouse: marriage started', 'date'],
                ...self::name('ben_ex1', 'Previous spouse'), ['ben_ex1_ended', 'Previous spouse: date marriage ended', 'date'],
            ],
            'Beneficiary: parents' => [...self::parent('ben_father', 'Father', true), ...self::parent('ben_mother', 'Mother', true)],
            'Beneficiary: children' => array_merge(...array_map(fn (int $n) => self::child("ben_child{$n}", "Person {$n}"), [1, 2, 3, 4])),
            'Beneficiary: employment history' => [
                ...self::job('ben_job1', 'Current work', 'Province', 'Postal code'), ...self::job('ben_job2', 'Previous work 1', 'Province', 'Postal code'), ...self::job('ben_job3', 'Previous work 2', 'Province', 'Postal code'),
            ],
        ];
    }

    private static function ukSettlement(): array
    {
        $person = fn (string $p, string $who): array => [["{$p}_given", "{$who}: given names", 'text'], ["{$p}_family", "{$who}: family name", 'text'], ["{$p}_dob", "{$who}: date of birth", 'date'], ["{$p}_nationality", "{$who}: country of nationality", 'text']];
        $living = fn (int $n): array => [["living{$n}_given", "Person {$n}: given name", 'text'], ["living{$n}_family", "Person {$n}: family name", 'text'], ["living{$n}_relationship", "Person {$n}: relationship to you", 'text'], ["living{$n}_reason", "Person {$n}: why do you live with this person?", 'text']];
        $trips = [];
        foreach (range(1, 5) as $n) {
            array_push($trips, ["uk_trip{$n}_date", "Visit {$n}: date you arrived in the UK", 'date'], ["uk_trip{$n}_length", "Visit {$n}: days, weeks, months or years", 'text']);
        }
        $others = [];
        foreach (range(1, 6) as $n) {
            array_push($others, ["trip{$n}_country", "Trip {$n}: country", 'text'], ["trip{$n}_date", "Trip {$n}: date", 'date'], ["trip{$n}_length", "Trip {$n}: days, weeks, months or years", 'text']);
        }

        return [
            'Personal information' => [
                ['surname_at_birth', 'Surname at birth', 'text'], ['place_of_birth', 'Place of birth', 'text'], ['country_of_birth', 'Country of birth', 'text'],
                ['civil_status', 'Relationship status', 'select', VisaWorksheets::CIVIL_STATUSES], ['phone', 'Phone number', 'text'], ['email', 'Email address', 'text'],
            ],
            'Addresses' => [
                ['home_address', "Applicant's home address", 'text'], ['years_at_address', 'How long have you lived at this address?', 'text'], ['home_ownership', 'Ownership status of your home', 'text'],
                ['previous_address', 'Previous home address (last 20 years)', 'text'], ['previous_years', 'How long did you live there?', 'text'], ['previous_ownership', 'Ownership status of that home', 'text'],
            ],
            'Dependents and accommodation' => [['dependents', 'Does anyone rely on you for financial support?', 'yesno'], ...$living(1), ...$living(2)],
            'Family in the UK: the sponsor' => [
                ['spon_given', 'Given names', 'text'], ['spon_family', 'Family name', 'text'], ['spon_dob', 'Date of birth', 'date'],
                ['spon_nationality', 'Nationality', 'text'], ['spon_other_nationality', 'Previously held any other nationality?', 'text'], ['spon_phone', 'Contact number in the UK', 'text'],
                ['spon_email', 'Email address', 'text'], ['spon_home_office', 'Home Office reference number, if any', 'text'], ['spon_ni', 'National Insurance number', 'handwritten'],
                ['spon_passport', 'Passport number', 'text'], ['spon_passport_by', 'Issuing authority', 'text'], ['spon_passport_on', 'Issue date', 'date'],
                ['spon_passport_until', 'Expiry date', 'date'], ['spon_address', 'Address in the UK', 'text'],
                ['spon_ownership', 'Ownership status of their home', 'text'], ['spon_bedrooms', 'Bedrooms in the property', 'text'], ['spon_rooms', 'Other rooms in the property', 'text'],
            ],
            'Finance: the sponsor\'s income' => [
                ['fin_given', 'Given names', 'text'], ['fin_family', 'Family name', 'text'], ['fin_dob', 'Date of birth', 'date'],
                ['fin_nationality', 'Nationality', 'text'], ['fin_phone', 'Contact number in the UK', 'text'], ['fin_email', 'Email address', 'text'],
                ['fin_threshold', 'Financial requirement threshold calculated', 'text'],
                ['fin_types', 'Types of income relied on to meet the financial requirement', 'checks', ['employed' => 'Employed', 'self_employed' => 'Self-employed', 'business' => 'Business', 'retired' => 'Retired']],
                ['fin_job', 'Current job title', 'text'], ['fin_employment', 'Type of employment', 'text'], ['fin_since', 'Current employment began', 'date'],
                ['fin_same_employer', 'Employed by the same employer for the 6 months before the application?', 'yesno'],
                ['fin_earns', 'What do they earn?', 'text'], ['fin_annual', 'Annual income before tax (GBP)', 'text'], ['fin_employer', 'Name of the employer', 'text'],
                ['fin_company_address', 'Company address', 'text'], ['fin_company_phone', 'Company phone number', 'text'], ['fin_company_email', 'Company email address', 'text'],
            ],
            'Family: parents' => [...$person('mother', 'Mother'), ...$person('father', 'Father')],
            'Family: children' => [...$person('child1', 'Child 1'), ...$person('child2', 'Child 2')],
            'Employment status of the applicant' => [
                ['occupation', 'Occupation', 'text'], ['yearly_income', 'Earnings from this job in a year', 'text'], ['other_income', 'Any other income or savings?', 'text'],
                ['trip_budget', 'How much money are you personally planning to spend on your visit to the UK?', 'text'],
                ['monthly_spending', 'Total amount you spend each month', 'text'], ['someone_paying', 'Anyone paying towards your visit?', 'text'],
            ],
            'Travel history: the UK' => [
                ['been_to_uk', 'Been to the UK in the past 10 years?', 'yesno'], ['uk_visits_count', 'How many times?', 'text'], ['uk_reason', 'Why were you in the UK?', 'text'],
                ...$trips,
                ['uk_visa_10y', 'Issued a UK visa in the past 10 years?', 'yesno'], ['uk_visa_applied', 'Date of application', 'date'],
            ],
            'Travel history: other countries' => [
                ['other_visits_count', 'How many times in the past 10 years have you visited Australia, Canada, New Zealand, the USA, Switzerland or the European Economic Area?', 'text'],
                ...$others,
            ],
        ];
    }

    private static function auPartner(): array
    {
        $person = fn (string $p, string $who = ''): array => [
            ...self::name($p, $who),
            ["{$p}_sex", self::of($who, 'sex'), 'select', self::SEX], ["{$p}_dob", self::of($who, 'date of birth'), 'date'], ["{$p}_birthplace", self::of($who, 'place of birth'), 'text'],
        ];
        $passport = fn (string $p, string $who = ''): array => [
            ["{$p}_passport", self::of($who, 'passport number'), 'text'], ["{$p}_passport_by", self::of($who, 'passport place of issue'), 'text'],
            ["{$p}_passport_on", self::of($who, 'passport date of issue'), 'date'], ["{$p}_passport_until", self::of($who, 'passport date of expiry'), 'date'],
        ];
        $member = fn (string $p, string $who): array => [
            ...$person($p, $who), ["{$p}_relationship", self::of($who, 'relationship to you'), 'text'], ["{$p}_national_id", self::of($who, 'has a national identity card?'), 'yesno'], ...$passport($p, $who),
        ];
        $relative = fn (string $p, string $who): array => [
            ...$person($p, $who), ["{$p}_civil", self::of($who, 'relationship status'), 'select', VisaWorksheets::CIVIL_STATUSES],
            ["{$p}_married_on", self::of($who, 'date of marriage, if married'), 'date'], ["{$p}_relationship", self::of($who, 'relationship to applicant'), 'text'],
        ];
        $previous = fn (string $p, string $who): array => [
            ...$person($p, $who), ["{$p}_civil", self::of($who, 'relationship status'), 'text'], ["{$p}_married_on", self::of($who, 'date of marriage'), 'date'], ["{$p}_ended", self::of($who, 'date marriage ended'), 'date'],
            ["{$p}_details", self::of($who, 'how and why the relationship ended'), 'long'],
        ];
        $residence = fn (string $p): array => [
            ["{$p}_address", 'Residential address', 'text'], ["{$p}_country", 'Country', 'text'], ["{$p}_suburb", 'Suburb / town', 'text'], ["{$p}_state", 'State / province', 'text'], ["{$p}_postal", 'Postal code', 'text'],
        ];
        $witness = fn (string $p, string $who): array => [
            ...$person($p, $who), ["{$p}_relationship", self::of($who, 'relationship to applicant'), 'text'], ["{$p}_occupation", self::of($who, 'occupation'), 'text'], ["{$p}_years", self::of($who, 'years known'), 'text'],
            ["{$p}_address", self::of($who, 'address'), 'text'], ["{$p}_suburb", self::of($who, 'suburb / town'), 'text'], ["{$p}_state", self::of($who, 'state / province'), 'text'], ["{$p}_postal", self::of($who, 'postal code'), 'text'],
            ["{$p}_phone", self::of($who, 'mobile phone'), 'text'], ["{$p}_email", self::of($who, 'email address'), 'text'],
        ];
        // Each person is a section of their own, so none is cut across two pages.
        $each = fn (string $title, string $prefix, int $count, \Closure $fields, string $who): array => collect(range(1, $count))
            ->mapWithKeys(fn (int $n) => ["{$title} {$n}" => $fields($prefix.$n, $who)])->all();

        return [
            'Applicant information' => [
                ['place_of_birth', 'Place of birth', 'text'], ['civil_status', 'Relationship status', 'select', VisaWorksheets::CIVIL_STATUSES], ['married_on', 'Date of marriage, if married', 'date'],
                ['other_names', 'Is this applicant currently, or have they ever been, known by any other names?', 'yesno'],
                ...self::name('other', 'Other name'), ['name_change_reason', 'Reason for name change', 'text'],
                ['passport_issued_by', 'Passport place of issue', 'text'], ['passport_issued_on', 'Passport date of issue', 'date'],
            ],
            'Health examination and previous travel' => [
                ['health_exam', 'Has this applicant undertaken a health examination for an Australian visa in the last 12 months?', 'yesno'],
                ['travelled_before', 'Has this applicant previously travelled to Australia?', 'yesno'],
            ],
            'Applicant: residence and contact' => [...$residence('app'), ['phone', 'Mobile phone', 'text'], ['email', 'Email address', 'text']],
            'Contact details for the second stage (permanent) visa' => $residence('second'),
            ...$each('Migrating family member', 'migrating', 2, $member, ''),
            ...$each('Non-migrating family member', 'staying', 5, $member, ''),
            'Applicant: father' => $relative('father', ''),
            'Applicant: mother' => $relative('mother', ''),
            ...$each('Applicant: other family member', 'relative', 2, $relative, ''),
            ...$each('Applicant: previous relationship', 'app_ex', 2, $previous, ''),
            'Applicant: visa history' => [
                ['visa_cancelled', 'Has the applicant or any person included in this application ever had a visa cancelled?', 'yesno'],
                ['visa_refused', 'Has the applicant or any person included in this application ever been refused an entry permit or visa to Australia?', 'yesno'],
            ],
            'Sponsor' => [...$person('spon'), ['spon_civil', 'Relationship status', 'select', VisaWorksheets::CIVIL_STATUSES], ...$passport('spon')],
            'Sponsor: residence and contact' => [...$residence('spon'), ['spon_phone', 'Mobile phone', 'text'], ['spon_email', 'Email address', 'text']],
            'Sponsor: father' => $relative('spon_father', ''),
            'Sponsor: mother' => $relative('spon_mother', ''),
            ...$each('Sponsor: other family member', 'spon_relative', 5, $relative, ''),
            ...$each('Sponsor: previous relationship', 'spon_ex', 2, $previous, ''),
            'Relationship information' => [
                ['rel_status', 'Relationship status', 'text'], ['rel_since', 'Date of marriage / relationship', 'date'], ['rel_place', 'Place of marriage', 'text'],
                ['rel_celebrant', 'Celebrant / officiant name', 'text'], ['rel_met_on', 'Date first met', 'date'], ['rel_met_at', 'Location of first meeting', 'text'],
                ['rel_met', 'Have the applicant and sponsor met in person since both turned 18?', 'yesno'],
                ['rel_genuine', 'Is the relationship between the applicant and the sponsor genuine and continuing?', 'yesno'],
                ['rel_commitment', 'Do they have a mutual commitment to a shared life as a married couple, or as de facto partners, to the exclusion of all others?', 'yesno'],
                ['rel_committed_on', 'Date they committed to a shared life together to the exclusion of all others', 'date'],
                ['rel_apart_details', 'Any periods lived separately and apart since then? Give details', 'long'],
                ['rel_freely', 'Has the applicant entered into the relationship freely, without force or coercion?', 'yesno'],
            ],
            'Relationship details: finances' => [['rel_financial_details', 'Financial aspects of the relationship', 'long']],
            'Relationship details: household' => [['rel_household_details', 'Nature of the household', 'long']],
            'Relationship details: social' => [['rel_social_details', 'Social aspects of the relationship', 'long']],
            'Relationship details: commitment' => [['rel_commitment_details', 'Nature of the commitment to each other', 'long']],
            'Relationship details: development' => [['rel_development_details', 'Development of the relationship', 'long']],
            ...$each('Supporting witness', 'witness', 2, $witness, ''),
        ];
    }

    private static function auCitizenship(): array
    {
        $parent = fn (string $p): array => [
            ["{$p}_family", 'Family name', 'text'], ["{$p}_given", 'Given name', 'text'], ["{$p}_dob", 'Date of birth', 'date'],
            ["{$p}_birthplace", 'Place of birth', 'text'], ["{$p}_passport", 'Passport number', 'text'],
            ["{$p}_au_citizen", "Was this parent an Australian citizen at the time of the applicant's birth?", 'yesno'],
            ["{$p}_excluded", 'Has this parent been excluded through a court of law from having custody or parental responsibility of the applicant?', 'yesno'],
            ["{$p}_naturalised", 'Was this parent born outside Australia and naturalised, or registered as an Australian citizen, before 8 October 1951?', 'yesno'],
        ];
        $residence = fn (string $p): array => [
            ["{$p}_address", 'Address', 'text'], ["{$p}_country", 'Country', 'text'], ["{$p}_suburb", 'Suburb / town', 'text'], ["{$p}_state", 'State / province', 'text'], ["{$p}_postal", 'Postal code', 'text'],
        ];

        return [
            'Passport details' => [['passport_country', 'Country of passport', 'text'], ['passport_issued_on', 'Date of issue', 'date'], ['passport_issued_by', 'Issuing authority', 'text']],
            'Surrogacy and adoption' => [['surrogacy', 'Was the applicant born through a surrogacy?', 'yesno'], ['adopted', 'Was the applicant adopted?', 'yesno']],
            'Citizenship details' => [
                ['held_citizenship', 'Has this applicant ever held citizenship of any country? Include all current and all previous citizenships held.', 'yesno'],
                ['citizenship1_country', 'Country', 'text'], ['citizenship1_status', 'Status', 'text'], ['citizenship1_date', 'Date acquired', 'date'],
            ],
            'Contact details' => [...$residence('home'), ['phone', 'Mobile phone', 'text'], ['email', 'Email address', 'text']],
            'Previous address' => [['had_previous', 'Has the applicant had any other residential addresses in the past five years?', 'yesno'], ...$residence('previous')],
            'Father' => $parent('father'),
            'Mother' => $parent('mother'),
        ];
    }

    /** "Father: date of birth", or "Date of birth" where the section already says who. */
    private static function of(string $who, string $label): string
    {
        return $who === '' ? ucfirst($label) : "{$who}: {$label}";
    }

    private static function name(string $p, string $who = ''): array
    {
        return [["{$p}_family", self::of($who, 'family name'), 'text'], ["{$p}_given", self::of($who, 'given name'), 'text'], ["{$p}_middle", self::of($who, 'middle name'), 'text']];
    }

    private static function address(string $p, string $state, string $zip, string $who = ''): array
    {
        return [
            ["{$p}_address", self::of($who, 'street number and name'), 'text'],
            ["{$p}_city", self::of($who, 'city or town'), 'text'], ["{$p}_state", $who === '' ? $state : "{$who}: ".strtolower($state), 'text'], ["{$p}_zip", $who === '' ? $zip : "{$who}: ".str_replace('Postal', 'postal', $zip), 'text'],
        ];
    }

    /** An address with the dates lived there. */
    private static function stay(string $p, string $who, string $state, string $zip): array
    {
        return [...self::address($p, $state, $zip, $who), ["{$p}_from", "{$who}: date from", 'date'], ["{$p}_to", "{$who}: date to", 'date']];
    }

    private static function job(string $p, string $who, string $state, string $zip): array
    {
        return [
            ["{$p}_employer", "{$who}: full name of employer", 'text'], ["{$p}_occupation", "{$who}: occupation", 'text'],
            ...self::address($p, $state, $zip, $who), ["{$p}_from", "{$who}: start date", 'date'], ["{$p}_to", "{$who}: end date", 'date'],
        ];
    }

    private static function parent(string $p, string $who, bool $province): array
    {
        return [
            ...self::name($p, $who), ["{$p}_dob", "{$who}: date of birth", 'date'], ["{$p}_birth_city", "{$who}: city / town of birth", 'text'],
            ...($province ? [["{$p}_birth_province", "{$who}: province or state of birth", 'text']] : []),
        ];
    }

    private static function child(string $p, string $who): array
    {
        return [...self::name($p, $who), ["{$p}_dob", "{$who}: date of birth", 'date'], ["{$p}_birthplace", "{$who}: place of birth", 'text']];
    }

    private static function contact(string $p): array
    {
        return [["{$p}_phone", 'Telephone number', 'text'], ["{$p}_mobile", 'Mobile number', 'text'], ["{$p}_email", 'Email address', 'text']];
    }

    private static function biographic(): array
    {
        return [
            ['pet_ethnicity', 'Ethnicity', 'select', ['hispanic' => 'Hispanic or Latino', 'not_hispanic' => 'Not Hispanic or Latino']],
            ['pet_eyes', 'Eye color', 'select', self::EYES], ['pet_hair', 'Hair color', 'select', self::HAIR],
            ['pet_race', 'Race', 'checks', self::RACE],
            ['pet_height_ft', 'Height (feet)', 'text'], ['pet_height_in', 'Height (inches)', 'text'], ['pet_weight', 'Weight (pounds)', 'text'],
        ];
    }
}
