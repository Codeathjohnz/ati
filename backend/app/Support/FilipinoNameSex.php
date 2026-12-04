<?php

namespace App\Support;

/**
 * Best-effort guess of sex from a (mostly Filipino) first name, used only
 * for trainees imported from the RP evaluation dataset, which records a
 * name but not sex. Explicit name lists first, then name endings that are
 * reliable in Filipino/Spanish naming; anything ambiguous returns null
 * ("Not specified") rather than a coin flip. Officers can correct it.
 */
class FilipinoNameSex
{
    private const FEMALE = [
        'maria', 'mary', 'ma', 'analyn', 'evelyn', 'jocelyn', 'marites', 'teresita', 'fe', 'princess', 'jennifer', 'jenifer', 'grace',
        'marivic', 'merlinda', 'gloria', 'arlyn', 'julieta', 'josephine', 'marilou', 'lucia', 'gemma', 'analiza', 'josefina', 'violeta',
        'lorna', 'eva', 'lina', 'norma', 'rebecca', 'amalia', 'arlene', 'judith', 'jonalyn', 'vilma', 'diva', 'elsie', 'emelita',
        'evangeline', 'letecia', 'leticia', 'nena', 'nenita', 'nilda', 'merlita', 'alma', 'hannah', 'janette', 'adelfa', 'janice',
        'aileen', 'jessa', 'angelina', 'jean', 'anita', 'anna', 'ana', 'annabilla', 'juliet', 'lady', 'joy', 'juanita', 'zenaida',
        'sherlita', 'victoria', 'cristy', 'carmelita', 'conrada', 'delia', 'maricel', 'lolita', 'ermelinda', 'elizabeth', 'ellen',
        'lucita', 'marlyn', 'emma', 'nida', 'myrna', 'perlita', 'rosemarie', 'rosita', 'rica', 'rea', 'genalyn', 'catherine',
        'gelda', 'grace', 'jesza', 'marilyn', 'cherry', 'raquel', 'flora', 'matilde', 'rachel', 'marciana', 'jesusa', 'gina',
        'marilou', 'arcenia', 'angelique', 'cherrybebs', 'kristine', 'christine', 'irene', 'susan', 'sarah', 'sheila', 'michelle',
        'melody', 'mylene', 'liza', 'lisa', 'luz', 'remedios', 'rosario', 'socorro', 'consuelo', 'amparo', 'dolores', 'mercedes',
        'carmen', 'pilar', 'beatriz', 'ruth', 'esther', 'edna', 'ester', 'shirley', 'helen', 'ellen', 'karen', 'joan', 'joanne',
        'jasmine', 'april', 'may', 'june', 'rose', 'charmaine', 'kimberly', 'abigail', 'girlie', 'baby', 'ging', 'rowena', 'edith',
        'imelda', 'nelia', 'lilia', 'cecilia', 'cynthia', 'divina', 'gemalyn', 'mae', 'aurora', 'precious', 'honey', 'lovely',
        'dianne', 'marianne', 'marie', 'agnes', 'ivy', 'marife', 'maribel', 'emely', 'emily', 'naomi', 'charity', 'elvie', 'sheryll',
        'sheryl', 'cheryl', 'genefer', 'salome', 'melany', 'melanie', 'erlynne', 'kathy', 'janet', 'janeth', 'jane', 'judy', 'ailen',
        'milagros', 'corazon', 'mercy', 'miraflor', 'eunice', 'ruby', 'mediatrix', 'bernadith', 'jenny', 'jelly', 'josie', 'rosalie',
        'nieves', 'haide', 'hayde', 'christy', 'vernajane', 'norie', 'queenny', 'elineth', 'rosedale', 'annilee', 'paz',
    ];

    private const MALE = [
        'john', 'jose', 'mark', 'joel', 'daniel', 'reynaldo', 'danilo', 'rolando', 'roger', 'samuel', 'christian', 'felix', 'noel',
        'ryan', 'antonio', 'jerry', 'emmanuel', 'james', 'gil', 'arnel', 'arnold', 'alfredo', 'victor', 'eduardo', 'luisito',
        'ruben', 'alvin', 'jeffrey', 'christopher', 'marlon', 'francisco', 'oliver', 'nestor', 'pedro', 'alan', 'allan', 'gregorio',
        'alfonso', 'arthur', 'julius', 'jorge', 'dennis', 'felomino', 'erwin', 'elmer', 'leo', 'leonard', 'marciano', 'marvin',
        'michael', 'melecio', 'paulino', 'pio', 'santiago', 'rodel', 'roel', 'randy', 'romeo', 'ronald', 'salvador', 'renato',
        'anthony', 'junior', 'jun', 'dolito', 'crizalde', 'fredo', 'renold', 'alven', 'oscar', 'alberto', 'rolindo', 'dether',
        'paul', 'jophet', 'juan', 'jovert', 'aldren', 'junkevin', 'jhon', 'jhonel', 'edgen', 'willy', 'william', 'wilfredo',
        'robert', 'roberto', 'ricardo', 'rodrigo', 'ramon', 'raul', 'rey', 'ray', 'joseph', 'josue', 'jesus', 'manuel', 'mario',
        'benjamin', 'carlos', 'cesar', 'david', 'ernesto', 'fernando', 'florencio', 'gerardo', 'gilbert', 'henry', 'ignacio',
        'isidro', 'jaime', 'jimmy', 'joey', 'jonathan', 'larry', 'lito', 'lorenzo', 'luis', 'marcelo', 'nelson', 'orlando',
        'pablo', 'patrick', 'peter', 'rafael', 'raymond', 'rene', 'ricky', 'rizalino', 'rommel', 'rudy', 'teodoro', 'tomas',
        'vicente', 'virgilio', 'wilson', 'zosimo', 'zosimel', 'arnulfo', 'bernardo', 'domingo', 'edwin', 'eric', 'gerry', 'harold',
        'jayson', 'jason', 'kenneth', 'kevin', 'lester', 'mike', 'neil', 'norberto', 'rogelio', 'romulo', 'sergio', 'simeon',
        'felipe', 'gerald', 'danny', 'marcos', 'marc', 'edward', 'melchor', 'eleazer', 'eleazar', 'andres', 'alex', 'richard',
        'johnny', 'hamlet', 'melvin', 'jemar', 'ramil', 'vince', 'jomar', 'roy', 'daryl', 'aljun', 'glen', 'abdul', 'jonas', 'brian',
        'jovannie', 'joeven', 'roland', 'zacarias', 'billy', 'julian', 'eddie', 'fermin', 'ronmar', 'kyle', 'cyril', 'johnbert',
        'joevani', 'joevanie', 'jhonry', 'castor', 'noli', 'bemboy', 'jerichson', 'jayar', 'crismor', 'jhundie', 'johnrionie', 'kian',
    ];

    public static function guess(?string $firstName): ?string
    {
        $first = strtolower(preg_replace('/[^A-Za-zñÑ]/u', '', explode(' ', trim((string) $firstName))[0] ?? ''));
        if ($first === '') {
            return null;
        }

        if (in_array($first, self::FEMALE, true)) {
            return 'Female';
        }
        if (in_array($first, self::MALE, true)) {
            return 'Male';
        }

        // Endings that are reliable in Filipino/Spanish given names.
        foreach (['lyn', 'lynn', 'ita', 'ina', 'ela', 'ella', 'ette', 'elle', 'ine', 'een', 'cel', 'beth', 'mae', 'rose'] as $end) {
            if (str_ends_with($first, $end)) {
                return 'Female';
            }
        }
        foreach (['ito', 'ando', 'ardo', 'erto', 'iano', 'ario', 'ino', 'cio', 'ulo', 'ndo', 'rlo', 'el'] as $end) {
            if (str_ends_with($first, $end) && ! str_ends_with($first, 'bel') && ! str_ends_with($first, 'ciel')) {
                return 'Male';
            }
        }
        if (strlen($first) >= 4 && str_ends_with($first, 'a')) {
            return 'Female';
        }
        if (strlen($first) >= 4 && str_ends_with($first, 'o')) {
            return 'Male';
        }

        return null; // not sure — leave "Not specified"
    }
}
