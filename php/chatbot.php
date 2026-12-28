<?php
// =====================================================================
// Menu chatbot - rule-based, answers ONLY from the database.
//
// How it works:
//  1. The question is normalised (lower case, no Latvian accents).
//  2. Keywords are recognised: a dish name, an allergen, an ingredient,
//     diet words (vegan, vegetarian), a category (dessert, drinks)
//     and a budget ("under 7 euro").
//  3. The matching dishes are taken from getMenuItems() - the same data
//     the menu page shows - and the answer is built from fixed sentences.
//
// The bot cannot invent anything: every dish, price and ingredient in an
// answer comes from a database row. Allergens are only reported if the
// administrator has marked them as "verified" for that dish.
// =====================================================================

require_once __DIR__ . '/menu_repository.php';

const ALLERGY_NOTE = 'If you have an allergy, please always inform our staff before ordering.';

/** Synonyms a guest might type => allergen name in the database */
const ALLERGEN_WORDS = [
    'gluten' => 'Gluten', 'wheat' => 'Gluten', 'coeliac' => 'Gluten', 'celiac' => 'Gluten',
    'crustacean' => 'Crustaceans', 'shrimp' => 'Crustaceans', 'prawn' => 'Crustaceans', 'crab' => 'Crustaceans', 'lobster' => 'Crustaceans',
    'egg' => 'Eggs',
    'fish' => 'Fish',
    'peanut' => 'Peanuts',
    'soy' => 'Soybeans', 'soya' => 'Soybeans', 'soybean' => 'Soybeans',
    'milk' => 'Milk', 'dairy' => 'Milk', 'lactose' => 'Milk',
    'nut' => 'Nuts', 'almond' => 'Nuts', 'hazelnut' => 'Nuts', 'walnut' => 'Nuts',
    'celery' => 'Celery',
    'mustard' => 'Mustard',
    'sesame' => 'Sesame',
    'sulphite' => 'Sulphites', 'sulfite' => 'Sulphites',
    'lupin' => 'Lupin',
    'mollusc' => 'Molluscs', 'mollusk' => 'Molluscs', 'mussel' => 'Molluscs', 'squid' => 'Molluscs', 'oyster' => 'Molluscs',
];

/** "Rupjmaizes kārtojums!" -> "rupjmaizes kartojums" */
function normalizeText(string $text): string
{
    $map = ['ā' => 'a', 'č' => 'c', 'ē' => 'e', 'ģ' => 'g', 'ī' => 'i', 'ķ' => 'k', 'ļ' => 'l',
            'ņ' => 'n', 'š' => 's', 'ū' => 'u', 'ž' => 'z', 'ö' => 'o', 'ä' => 'a', 'ü' => 'u', '€' => ' euro '];
    $text = strtr(mb_strtolower($text, 'UTF-8'), $map);
    $text = preg_replace('/[^a-z0-9.,\s-]/', ' ', $text);
    return trim(preg_replace('/\s+/', ' ', $text));
}

/** Words of a normalised text with a simple plural "s" removed (eggs -> egg) */
function wordsOf(string $normalized): array
{
    $words = preg_split('/[\s,.-]+/', $normalized, -1, PREG_SPLIT_NO_EMPTY);
    return array_map(fn($w) => strlen($w) > 3 && str_ends_with($w, 's') && !str_ends_with($w, 'ss') ? substr($w, 0, -1) : $w, $words);
}

/**
 * Finds the dish the guest is asking about. Allows small typing errors
 * (Levenshtein distance) so "karbonade" or "sklandrausys" still match.
 */
function findMentionedDish(string $q, array $items): ?array
{
    $qWords = preg_split('/\s+/', $q);
    $best = null;
    $bestDistance = PHP_INT_MAX;
    foreach ($items as $item) {
        $name = normalizeText($item['name']);
        if (str_contains($q, $name)) {
            return $item;                                   // exact match wins
        }
        $len = count(explode(' ', $name));
        for ($i = 0; $i + $len <= count($qWords); $i++) {
            $chunk = implode(' ', array_slice($qWords, $i, $len));
            $distance = levenshtein($chunk, $name);
            $allowed = strlen($name) >= 8 ? 2 : (strlen($name) >= 5 ? 1 : 0);
            if ($distance <= $allowed && $distance < $bestDistance) {
                $best = $item;
                $bestDistance = $distance;
            }
        }
    }
    return $best;
}

/** Allergens mentioned in the question, e.g. ["Gluten", "Milk"] */
function findMentionedAllergens(array $words): array
{
    $found = [];
    foreach ($words as $w) {
        if (isset(ALLERGEN_WORDS[$w])) {
            $found[ALLERGEN_WORDS[$w]] = true;
        }
    }
    return array_keys($found);
}

/** Ingredients from the database that appear in the question */
function findMentionedIngredients(string $q, array $words, array $items): array
{
    $all = [];
    foreach ($items as $item) {
        foreach ($item['ingredients'] as $ing) {
            $all[$ing] = true;
        }
    }
    $found = [];
    foreach (array_keys($all) as $ing) {
        $n = normalizeText($ing);
        $singular = implode(' ', wordsOf($n));
        if (preg_match('/\b' . preg_quote($n, '/') . '\b/', $q) || str_contains(' ' . implode(' ', $words) . ' ', ' ' . $singular . ' ')) {
            $found[] = $ing;
        }
    }
    return $found;
}

/** One dish as a short list line: "Karbonāde – 12.00 € (vegetarian)" */
function dishLine(array $item): string
{
    $diet = $item['is_vegan'] ? ' (vegan)' : ($item['is_vegetarian'] ? ' (vegetarian)' : '');
    return $item['name'] . ' – ' . formatPrice($item['price']) . $diet;
}

/**
 * Main function. Returns ['reply' => text, 'list' => [lines]].
 */
function answerQuestion(mysqli $conn, string $message): array
{
    $q = normalizeText($message);
    $words = wordsOf($q);
    $has = fn(array $keys) => (bool)array_intersect($keys, $words);

    $allItems = getMenuItems($conn, false);                         // includes unavailable dishes
    $items = array_filter($allItems, fn($i) => $i['is_available']);   // what guests can order

    if ($q === '') {
        return helpAnswer();
    }

    // ---------- Greetings / help / non-menu topics ----------
    if (preg_match('/^(hi|hello|hey|good (morning|evening|day)|sveiki|labdien|privet)\b/', $q) && count($words) <= 3) {
        return ['reply' => "Hello! 👋 I can answer questions about our menu.", 'list' => helpExamples()];
    }
    if ($has(['help']) || str_contains($q, 'what can you')) {
        return helpAnswer();
    }
    if ($has(['reservation', 'reserve', 'book', 'booking', 'table'])) {
        return ['reply' => "You can book a table on the Reservation page. Larger groups are welcome – tables are joined automatically.", 'list' => []];
    }
    if ($has(['open', 'opening', 'hour', 'close'])) {
        return ['reply' => "We are open from 11:00 to 23:00. The kitchen is open until 21:00 (last reservation 21:00).", 'list' => []];
    }

    $allergens   = findMentionedAllergens($words);
    $dish        = findMentionedDish($q, $allItems);
    $askAllergen = $allergens || $has(['allergen', 'allergy', 'allergie', 'allergic', 'free', 'intolerance', 'intolerant']);
    // Safety rule: when an allergen is mentioned, the bot EXCLUDES it by default
    // ("I am allergic to nuts", "I can't eat gluten", "gluten-free").
    // Dishes that contain an allergen are only listed for explicit questions
    // such as "Which dishes contain gluten?".
    $asksContaining = $has(['contain', 'contains', 'containing', 'include', 'includes']) || preg_match('/\bwith (gluten|milk|egg|nut|fish|soy|sesame|celery|mustard|lupin|peanut)/', $q);
    $negativeWords  = $has(['without', 'no', 'free', 'avoid', 'not', 'allergic', 'allergy', 'allergie', 'intolerance', 'intolerant', 'sensitive', 'cannot', 'cant', 'dont'])
                      || preg_match('/\b(can|do) ?n?o?t\b|can t\b|don t\b/', $q) || str_contains($q, '-free');
    $negative       = $negativeWords || !$asksContaining;

    // ---------- 1. Question about ONE dish ----------
    if ($dish !== null) {
        $name = $dish['name'];
        $unavailable = $dish['is_available'] ? '' : "\n(Note: $name is currently not available.)";

        if ($askAllergen) {
            if (!$dish['allergens_verified']) {
                return ['reply' => "I don't have verified allergen information for $name yet, so I can't answer that safely. Please ask our staff – they will check it for you.$unavailable", 'list' => []];
            }
            if ($allergens) {
                $lines = [];
                foreach ($allergens as $a) {
                    $lines[] = in_array($a, $dish['allergens'], true) ? "$a: yes, $name contains $a." : "$a: no, $name does not contain $a.";
                }
                return ['reply' => "Verified allergen information for $name:", 'list' => array_merge($lines, [ALLERGY_NOTE])];
            }
            $text = $dish['allergens'] ? "$name contains: " . implode(', ', $dish['allergens']) . '.' : "$name contains none of the 14 declarable allergens.";
            return ['reply' => $text . "$unavailable\n" . ALLERGY_NOTE, 'list' => []];
        }

        // ingredients / price / general info
        $parts = ["$name – " . formatPrice($dish['price']) . '.'];
        if ($dish['description']) {
            $parts[] = $dish['description'] . '.';
        }
        $parts[] = $dish['ingredients']
            ? 'Ingredients: ' . implode(', ', $dish['ingredients']) . '.'
            : "I don't have an ingredient list for $name in our system – please ask our staff.";
        if ($dish['is_vegan']) {
            $parts[] = 'It is vegan.';
        } elseif ($dish['is_vegetarian']) {
            $parts[] = 'It is vegetarian.';
        } elseif ($has(['vegetarian', 'vegan', 'veggie', 'meat'])) {
            $parts[] = 'It is not marked as vegetarian.';
        }
        return ['reply' => implode(' ', $parts) . $unavailable, 'list' => []];
    }

    // ---------- 2. Search over the whole menu with filters ----------
    $filters = [];
    $result = $items;

    if ($has(['vegan'])) {
        $result = array_filter($result, fn($i) => $i['is_vegan']);
        $filters[] = 'vegan';
    } elseif ($has(['vegetarian', 'veggie', 'veg']) || preg_match('/\b(without|no) meat\b|meatless|meat-free/', $q)) {
        $result = array_filter($result, fn($i) => $i['is_vegetarian']);
        $filters[] = 'vegetarian';
    }

    $category = null;
    if ($has(['dessert', 'sweet', 'cake'])) {
        $category = 'dessert';
    } elseif ($has(['drink', 'beverage', 'drinks'])) {
        $category = 'drinks';
    } elseif ($has(['food', 'main', 'meal', 'eat', 'dish'])  && !$has(['drink'])) {
        $category = 'food';
    }
    if ($category) {
        $result = array_filter($result, fn($i) => $i['categorie'] === $category);
        $filters[] = strtolower(MENU_CATEGORIES[$category]);
    } elseif (preg_match('/\b(dish|dishes|meal|meals)\b/', $q)) {
        // "vegetarian dishes" means food and desserts, not drinks
        $result = array_filter($result, fn($i) => $i['categorie'] !== 'drinks');
    }
    if ($has(['soup'])) {
        $result = array_filter($result, fn($i) => str_contains(normalizeText($i['name'] . ' ' . $i['description']), 'soup')
                                                 || str_contains(normalizeText($i['name']), 'zupa'));
        $filters[] = 'soups';
    }

    // Budget: "under 7", "below 6.50 euro", "max 8", "up to 10", "less than 5"
    if (preg_match('/(under|below|less than|max|maximum|up to|cheaper than|within|budget of|budget)\s*(\d+(?:[.,]\d{1,2})?)/', $q, $m)) {
        $limit = (float)str_replace(',', '.', $m[2]);
        $result = array_filter($result, fn($i) => (float)$i['price'] <= $limit);
        $filters[] = 'up to ' . formatPrice($limit);
    } elseif (preg_match('/between\s*(\d+(?:[.,]\d{1,2})?)\s*(?:and|-)\s*(\d+(?:[.,]\d{1,2})?)/', $q, $m)) {
        [$lo, $hi] = [(float)str_replace(',', '.', $m[1]), (float)str_replace(',', '.', $m[2])];
        $result = array_filter($result, fn($i) => (float)$i['price'] >= $lo && (float)$i['price'] <= $hi);
        $filters[] = 'between ' . formatPrice($lo) . ' and ' . formatPrice($hi);
    }

    // Ingredients from the database: "with bacon" / "without pork"
    foreach (findMentionedIngredients($q, $words, $items) as $ing) {
        $pattern = '/(without|no|not|free of|avoid)\s+(\w+\s+)?' . preg_quote(normalizeText($ing), '/') . '/';
        if (preg_match($pattern, $q)) {
            $result = array_filter($result, fn($i) => !in_array($ing, $i['ingredients'], true));
            $filters[] = "without $ing";
        } else {
            $result = array_filter($result, fn($i) => in_array($ing, $i['ingredients'], true));
            $filters[] = "with $ing";
        }
    }

    // Allergen filter: only dishes with VERIFIED allergen data are ever recommended
    $skippedUnverified = 0;
    if ($allergens) {
        $before = count($result);
        $verified = array_filter($result, fn($i) => $i['allergens_verified']);
        $skippedUnverified = $before - count($verified);
        if ($negative) {
            $result = array_filter($verified, fn($i) => !array_intersect($allergens, $i['allergens']));
            $filters[] = 'without ' . implode(', ', $allergens);
        } else {
            $result = array_filter($verified, fn($i) => (bool)array_intersect($allergens, $i['allergens']));
            $filters[] = 'containing ' . implode(', ', $allergens);
        }
    }

    $wantsCheap = $has(['cheap', 'cheapest', 'inexpensive', 'affordable']);
    $wantsList  = $filters || $wantsCheap || $has(['menu', 'recommend', 'suggest', 'offer', 'have', 'serve', 'option', 'list', 'all']);

    if (!$wantsList) {
        return helpAnswer("Sorry, I didn't quite understand that.");
    }

    usort($result, fn($a, $b) => (float)$a['price'] <=> (float)$b['price']);
    if ($wantsCheap) {
        $result = array_slice($result, 0, 3);
        $filters[] = 'cheapest';
    }

    $label = $filters ? implode(', ', $filters) : 'all';
    $note = $skippedUnverified
        ? "\n$skippedUnverified dish(es) are not included because their allergen information is not yet verified – please ask our staff about them."
        : '';
    $note .= $allergens ? "\n" . ALLERGY_NOTE : '';

    if (!$result) {
        return ['reply' => "Sorry, there are currently no dishes matching: $label." . $note, 'list' => []];
    }
    return [
        'reply' => "Here is what I found ($label):",
        'list'  => array_merge(array_map('dishLine', $result), $note ? [trim($note)] : []),
    ];
}

function helpExamples(): array
{
    return [
        'Which vegetarian dishes do you have?',
        'What desserts are there?',
        'Dishes under 7 euro',
        'What is in Karbonāde?',
        'Is there gluten in Medus kūka?',
        'Gluten-free dishes',
    ];
}

function helpAnswer(string $prefix = ''): array
{
    return [
        'reply' => trim($prefix . " I can answer questions about our menu, for example:"),
        'list'  => helpExamples(),
    ];
}
