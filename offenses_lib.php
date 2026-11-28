<?php
require_once 'auth.php';

const OFFENSE_CATALOG = [

    'Minor Offense' => [
        'sanctions' => [
            'Verbal Warning',
            'Written Reprimand',
            'Written Reprimand & Corrective Reinforcement (minimum of three (3) school days, maximum of seven (7) school days)',
        ],
        'offenses' => [
            'Non-adherence to the "STI Student Decorum"',
            'Discourtesy towards any member of the STI community including campus visitors',
            'Non-wearing of school uniform, improper use of school uniform or ID inside school premises',
            'Wearing inappropriate campus attire',
            'Losing or forgetting one\'s ID three (3) times',
            'Disrespect to national symbols or any other similar infraction',
            'Irresponsible or improper use of school property',
            'Gambling in any form within the school premises or during official functions',
            'Staying or eating inside the classroom without permission from the school administrator or management',
            'Disruption of classes: failure to turn off or put into silent mode mobile phones and other similar gadgets',
            'Disruption of classes: unauthorized use of social media, digital messaging, or any form of user account',
            'Disruption of activities: unruly behavior or conduct during assemblies and the like',
            'Exhibiting displays of affection that negatively affect the reputation of the individuals',
            'Violation of classroom, laboratory, library, and other school offices procedure',
            'Possession of cigarettes or vapes',
            'Bringing of pets in the school premises',
            'Other minor offense (not listed)',
        ],
    ],

    'Major Offense - Category A' => [
        'sanctions' => [
            'Written Reprimand & Corrective Reinforcement (minimum of three (3) school days, maximum of seven (7) school days)',
            'Suspension (minimum of three (3) school days, maximum of seven (7) school days)',
            'Non-readmission',
        ],
        'offenses' => [
            'More than three (3) commissions of any minor offense',
            'Lending/borrowing school ID, wearing, or using tampered ID',
            'Smoking or vaping inside the campus',
            'Entering the campus in a state of intoxication, bringing, and/or drinking liquor inside the campus',
            'Allowing a non-STI individual to enter the campus without official business or transaction',
            'Cheating: copying and/or willfully allowing another to copy during an examination or assessment',
            'Cheating: using "Codigo" or unauthorized resources during an examination or assessment',
            'Cheating: plagiarism',
            'Cheating: communicating with another student or person during an examination or test without permission',
            'Cheating: having somebody else take an examination or test, or prepare a required report or assignment',
            'Cheating: leaking of examination questions or answer keys to another student/s',
            'Other Category A offense (not listed)',
        ],
    ],

    'Major Offense - Category B' => [
        'sanctions' => [
            'Suspension (minimum of three (3) school days, maximum of seven (7) school days)',
            'Non-readmission',
        ],
        'offenses' => [
            'Vandalizing, damaging, or destroying property of any member of the STI community, visitors, or guests on campus',
            'Posting or uploading statements, photos, videos, or images disrespectful to the STI Brand or any individual',
            'Recording and uploading photos, videos, or images that violate the data privacy of another individual',
            'Going to places of ill repute while wearing the school uniform',
            'Issuing a false testimony during official investigations',
            'Use of profane language that expresses grave insult toward any member of the STI community',
            'Other Category B offense (not listed)',
        ],
    ],

    'Major Offense - Category C' => [
        'sanctions' => [
            'Suspension (minimum of seven (7) school days, maximum of 10 school days)',
            'Non-readmission',
        ],
        'offenses' => [
            '"Hacking" attacks on the computer system of the school or other institutions or both',
            'Stealing, tampering, or forgery of records and receipts',
            'Theft or robbery of school property or those belonging to school officials, personnel, students, visitors, and guests',
            'Unauthorized copying, distribution, modification, or exhibition of eLMS or other STI learning materials',
            'Embezzlement and malversation of school or organization funds or property',
            'Disruption of academic functions or school activities through illegal assemblies, demonstrations, boycotts, pickets, or mass actions',
            'Any act of immorality',
            'Any act of bullying (physical, cyber, and verbal)',
            'Participation in brawls or infliction of physical injuries within or outside school premises',
            'Physical assault upon another within or outside the school premises',
            'Use of prohibited drugs or chemicals in any form within and outside the school premises',
            'Giving false or malicious fire alarms and bomb threats',
            'Use of fire protective or firefighting equipment other than for firefighting (unless justified in an emergency)',
            'Other Category C offense (not listed)',
        ],
    ],

    'Major Offense - Category D' => [
        'sanctions' => [
            'Exclusion/Expulsion',
        ],
        'offenses' => [
            'Possession or sale of prohibited drugs or chemicals, or any illegal drug paraphernalia, within and outside the school premises',
            'Continued use and "confirmed positive" of prohibited drugs or chemicals for the second time, even after an intervention',
            'Carrying or possession of firearms, deadly weapons, and explosives within and outside the school premises',
            'Membership or affiliation in organizations that employ or advocate illegal rites or ceremonies, including hazing and initiation',
            'Participation in illegal rites, ceremonies, and ordeals, including hazing and initiation',
            'Commission of a crime involving moral turpitude (such as rape, forgery, estafa, acts of lasciviousness, moral depravity, murder, and homicide)',
            'Commission of acts constituting sexual harassment (Student Manual and Republic Act 7877, Anti-Sexual Harassment Act of 1995)',
            'Acts of subversion, sedition, or insurgency',
            'Other Category D offense (not listed)',
        ],
    ],
];

function offense_category_labels(): array {
    return array_keys(OFFENSE_CATALOG);
}

function offense_map(): array {
    $map = [];
    foreach (OFFENSE_CATALOG as $cat => $d) {
        foreach ($d['offenses'] as $o) $map[$o] = $cat;
    }
    return $map;
}

function offense_category_of(string $offense): ?string {
    return offense_map()[$offense] ?? null;
}

function prior_offenses(mysqli $conn, string $stu_id, string $category): int {
    return (int)db_rows($conn, 'SELECT COUNT(*) n FROM cases WHERE stu_id = ? AND offense_category = ?', 'ss', [$stu_id, $category])[0]['n'];
}

function offense_sanction(string $category, int $prior): string {
    $ladder = OFFENSE_CATALOG[$category]['sanctions'] ?? [];
    if (!$ladder) return '';
    if (count($ladder) === 1) return $ladder[0];

    $nth      = $prior + 1;
    $ordinals = [1 => 'First', 2 => 'Second', 3 => 'Third'];
    $text     = $ladder[min($nth, count($ladder)) - 1];
    $out      = $nth <= count($ladder) ? $ordinals[$nth] . ' offense: ' . $text : 'Repeat offense (#' . $nth . '): ' . $text;

    if ($category === 'Minor Offense' && $nth > 3) $out .= ' - more than three minor offenses is a Major Offense - Category A, please review';
    return mb_substr($out, 0, 255);
}
