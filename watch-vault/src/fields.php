<?php
declare(strict_types=1);
defined('WV') or exit;

/*
 * The spec fields of a watch, in the order they appear on screen.
 *
 * Each one is a column in the watches table. To add a field, add a line here:
 * the column is created the next time the app loads. Removing a line hides the
 * field but keeps its data in the database.
 *
 * 'suggest' fields offer a dropdown of common values plus everything you have
 * typed before.
 */
function watch_field_groups(): array
{
    return [
        'Identity' => [
            'model'           => ['label' => 'Model', 'hint' => 'e.g. Submariner Date'],
            'reference'       => ['label' => 'Reference', 'hint' => 'e.g. 126610LN'],
            'collection'      => ['label' => 'Collection / family', 'hint' => 'e.g. Professional', 'suggest' => []],
            'nickname'        => ['label' => 'Nickname', 'hint' => 'e.g. Pepsi, Hulk'],
            'year_from'       => ['label' => 'Made from', 'hint' => 'e.g. 1953'],
            'year_to'         => ['label' => 'Made until', 'hint' => 'or "present"'],
            'limited_edition' => ['label' => 'Limited edition', 'hint' => 'e.g. 500 pieces'],
        ],
        'Movement' => [
            'movement_type' => ['label' => 'Movement', 'suggest' => ['Automatic', 'Manual wind', 'Quartz', 'Solar quartz', 'Spring Drive', 'Kinetic', 'Meca-quartz']],
            'caliber'       => ['label' => 'Calibre', 'hint' => 'e.g. 3235'],
            'base_caliber'  => ['label' => 'Base calibre', 'hint' => 'e.g. ETA 2824-2'],
            'power_reserve' => ['label' => 'Power reserve', 'hint' => 'e.g. 70 hours'],
            'frequency'     => ['label' => 'Frequency', 'hint' => 'e.g. 28,800 vph (4 Hz)'],
            'jewels'        => ['label' => 'Jewels'],
            'complications' => ['label' => 'Complications', 'hint' => 'e.g. Date, GMT, chronograph'],
        ],
        'Case' => [
            'case_diameter'    => ['label' => 'Diameter', 'hint' => 'mm'],
            'case_thickness'   => ['label' => 'Thickness', 'hint' => 'mm'],
            'lug_to_lug'       => ['label' => 'Lug to lug', 'hint' => 'mm'],
            'lug_width'        => ['label' => 'Lug width', 'hint' => 'mm'],
            'case_material'    => ['label' => 'Case material', 'suggest' => ['Stainless steel', '904L steel', 'Titanium', 'Yellow gold', 'White gold', 'Rose gold', 'Platinum', 'Bronze', 'Ceramic', 'Carbon', 'Two-tone']],
            'case_back'        => ['label' => 'Case back', 'suggest' => ['Solid', 'Display (sapphire)', 'Screw-down', 'Engraved']],
            'bezel'            => ['label' => 'Bezel', 'suggest' => ['Fixed', 'Unidirectional rotating', 'Bidirectional rotating', 'Internal rotating', 'Ceramic insert', 'Aluminium insert']],
            'crystal'          => ['label' => 'Crystal', 'suggest' => ['Sapphire', 'Sapphire, anti-reflective', 'Domed sapphire', 'Hesalite', 'Acrylic', 'Mineral']],
            'crown'            => ['label' => 'Crown', 'suggest' => ['Screw-down', 'Push-pull']],
            'water_resistance' => ['label' => 'Water resistance', 'hint' => 'e.g. 300 m'],
        ],
        'Dial and strap' => [
            'dial_colour'  => ['label' => 'Dial colour', 'suggest' => ['Black', 'White', 'Silver', 'Blue', 'Green', 'Grey', 'Champagne', 'Cream', 'Brown', 'Salmon', 'Meteorite', 'Skeleton']],
            'dial_details' => ['label' => 'Dial details', 'hint' => 'indices, texture, printing'],
            'hands'        => ['label' => 'Hands', 'suggest' => ['Mercedes', 'Sword', 'Dauphine', 'Baton', 'Leaf', 'Snowflake', 'Arrow', 'Cathedral']],
            'lume'         => ['label' => 'Lume', 'suggest' => ['Super-LumiNova', 'Chromalight', 'Tritium', 'Radium', 'None']],
            'strap'        => ['label' => 'Bracelet / strap', 'suggest' => ['Oyster bracelet', 'Jubilee bracelet', 'Leather strap', 'Rubber strap', 'NATO strap', 'Mesh bracelet']],
            'clasp'        => ['label' => 'Clasp', 'suggest' => ['Folding clasp', 'Deployant', 'Pin buckle', 'Glidelock', 'Easylink']],
        ],
        'Value' => [
            'retail_price' => ['label' => 'Retail price', 'hint' => 'e.g. £8,950 (2024)'],
            'market_value' => ['label' => 'Market value', 'hint' => 'e.g. £11,000 (Dec 2026)'],
        ],
        'My watch' => [
            'serial_number'  => ['label' => 'Serial number'],
            'purchase_date'  => ['label' => 'Bought on', 'hint' => 'e.g. 2024-06-12'],
            'purchase_price' => ['label' => 'Price paid'],
            'purchased_from' => ['label' => 'Bought from', 'suggest' => []],
            'watch_condition' => ['label' => 'Condition', 'suggest' => ['New', 'Unworn', 'Excellent', 'Very good', 'Good', 'Fair', 'Needs service']],
            'box_papers'     => ['label' => 'Box and papers', 'suggest' => ['Full set', 'Box only', 'Papers only', 'Watch only']],
        ],
    ];
}

/** Flat list: column name => definition (with its group). */
function watch_fields(): array
{
    $out = [];
    foreach (watch_field_groups() as $group => $fields) {
        foreach ($fields as $k => $def) {
            $out[$k] = $def + ['group' => $group];
        }
    }
    return $out;
}

/** The long-text fields, shown as their own sections. */
function watch_text_fields(): array
{
    return [
        'summary' => ['label' => 'Summary', 'hint' => 'A sentence or two: what this watch is and why it matters.', 'rows' => 3],
        'history' => ['label' => 'History', 'hint' => 'The story of the model: origins, generations, famous wearers. Blank line = new paragraph; "- " for lists; **bold**; [[Name]] links to a folder or watch.', 'rows' => 10],
        'notes'   => ['label' => 'Notes', 'hint' => 'Anything else: buying tips, quirks, what to check, your impressions.', 'rows' => 6],
    ];
}

function statuses(): array
{
    return [
        'research' => 'Research',
        'wishlist' => 'Wishlist',
        'owned'    => 'In my collection',
        'sold'     => 'Previously owned',
    ];
}
