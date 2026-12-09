<?php
/**
 * Renders the shared controls with dynamic ids, Alpine bindings and legacy hook classes, no database needed, and exits 1 on a mismatch.
 *   php scripts/render-controls.php
 */
$app = require __DIR__.'/_view-app.php';
$render = fn (string $t) => preg_replace('/\s+/', ' ', trim(\Illuminate\Support\Facades\Blade::render($t)));
$cases = [
    'static id from name' => ['<x-ui.input name="email" />', ['id="f-email"', 'name="email"', 'class="kc-input"']],
    'explicit id wins' => ['<x-ui.input name="email" id="bc-email" />', ['id="bc-email"']],
    'alpine dynamic id and model' => ['<x-ui.input ::id="\'it-desc-\' + index" ::name="\'items[\'+index+\'][description]\'" x-model="item.description" />', [':id="\'it-desc-\' + index"', ':name="', 'x-model="item.description"']],
    'old off' => ['<x-ui.input name="q" :old="false" />', ['name="q"']],
    'textarea passes attrs' => ['<x-ui.textarea name="notes" rows="2" maxlength="1000">hi</x-ui.textarea>', ['id="f-notes"', 'maxlength="1000"', '>hi</textarea>']],
    'select passes model' => ['<x-ui.select name="m" x-model="v" @change="go()"><option>a</option></x-ui.select>', ['x-model="v"', '@change="go()"', 'class="kc-select"']],
    'button legacy classes' => ['<x-ui.button variant="primary" legacy type="submit">Go</x-ui.button>', ['kc-btn kc-btn--primary btn btn-primary', 'type="submit"']],
    'button plain' => ['<x-ui.button>Go</x-ui.button>', ['class="kc-btn kc-btn--secondary"', 'type="button"']],
    'input attrs array' => ['<x-ui.input name="mobile" id="bc-mobile" :old="false" :attrs="[\'inputmode\' => \'numeric\', \'data-rule\' => \'mobile\']" />', ['inputmode="numeric"', 'data-rule="mobile"', 'id="bc-mobile"', 'kc-input']],
    'filter select' => ['<form><x-ui.filter-select name="show" label="Loan state" selected="paid" :options="[[\'\', \'All\', 26], [\'active\', \'Active loan\', 19], [\'paid\', \'Fully paid\', 2]]" /></form>', ['class="kc-sr"', 'for="fs-show"', 'name="show"', 'id="fs-show"', '<option value="" >All (26)', '<option value="paid" selected>Fully paid (2)', 'requestSubmit()', '<noscript>']],
    'dark button' => ['<x-ui.button legacy variant="dark" type="submit">Generate</x-ui.button>', ['kc-btn--primary', 'btn btn-dark', '>Generate</button>', 'type="submit"']],
    'success link' => ['<x-ui.button legacy variant="success" :href="\'/x\'">Go</x-ui.button>', ['btn btn-success', 'href="/x"', '>Go</a>']],
    'tight icon slot' => ['<x-ui.button legacy variant="danger"><x-icon name="x" size="16" />Pre-Close</x-ui.button>', ['</svg>Pre-Close</button>', 'btn btn-danger']],
    'check' => ['<x-ui.check name="confirm" value="1" required x-model="ok">I agree</x-ui.check>', ['class="kc-check', 'type="checkbox"', 'name="confirm"', 'required', 'x-model="ok"', 'I agree</label>']],
    'radio' => ['<x-ui.check type="radio" name="p" value="a">A</x-ui.check>', ['type="radio"', 'value="a"']],
    'file input' => ['<x-ui.file-input name="file" accept=".pdf" required data-x="1" />', ['type="file"', 'class="kc-file"', 'name="file"', 'accept=".pdf"', 'required', 'data-x="1"']],
    'tablist' => ['<x-ui.tablist label="Staff"><x-ui.tab selected id="t1" aria-controls="p1" class="st-tab">A</x-ui.tab><x-ui.tab id="t2" class="st-tab">B</x-ui.tab></x-ui.tablist>', ['role="tablist"', 'aria-label="Staff"', 'aria-selected="true"', 'aria-selected="false"', 'tabindex="-1"', 'st-tab', 'is-on']],
    'toggle group' => ['<x-ui.toggle-group label="View"><button type="button" aria-pressed="true">A</button></x-ui.toggle-group>', ['class="kc-seg"', 'role="group"', 'aria-label="View"']],
    'settings save button' => ['<x-ui.button legacy variant="primary" type="submit" class="rs-save" disabled ::disabled="saving || !dirty" ::aria-busy="saving"><span>Save</span></x-ui.button>', ['rs-save', 'btn btn-primary', ' disabled', ':disabled="saving || !dirty"', ':aria-busy="saving"', 'type="submit"']],
    'settings discard button' => ['<x-ui.button legacy class="rs-discard" hidden ::hidden="!dirty" @click="discard()">Discard</x-ui.button>', ['rs-discard', 'btn btn-secondary', ' hidden', ':hidden="!dirty"', '@click="discard()"', 'type="button"']],
    'staff disabled add' => ['<x-ui.button legacy disabled aria-describedby="st-limit-help">Add</x-ui.button>', ['aria-describedby="st-limit-help"', ' disabled', 'btn btn-secondary']],
    'button extra class and data' => ['<x-ui.button class="fm-add-item" data-autosave-add-row @click="add()">+</x-ui.button>', ['fm-add-item', 'data-autosave-add-row', '@click="add()"']],
];
$fail = 0;
foreach ($cases as $name => [$tpl, $needles]) {
    $out = $render($tpl);
    foreach ($needles as $n) {
        if (! str_contains($out, $n)) { $fail++; fwrite(STDERR, "FAIL $name: missing  $n\n   got: $out\n"); }
    }
}
echo $fail ? "$fail failure(s)\n" : count($cases)." control cases ok\n";
exit($fail ? 1 : 0);
