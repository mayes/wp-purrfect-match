<?php
/**
 * PROTOTYPE — throwaway. Do not merge to main.
 *
 * Question: what should the Shortlist and the built-in Adoption form look like?
 * Plan: three structurally different variants on the existing public preview
 * page, switchable via ?variant=A|B|C and the floating bottom bar.
 *   A  Docked bar: toggle on each Card, bar pinned to the Widget's bottom,
 *      form opens inline below the grid as one long page.
 *   B  Drawer: heart on each photo, a Shortlist chip opens a side drawer that
 *      holds the list and a short multi-step form.
 *   C  Stepper: "Select" on each Card, a strip above the grid, and Apply
 *      replaces the grid with a full-width four-step flow.
 * Each variant also shows the "Applications are paused" state (form mode Off).
 * State is in memory only; nothing is submitted anywhere. Form questions are
 * placeholders until the real question list arrives.
 *
 * Run: php -S 127.0.0.1:8765 from the repo root, then open
 *      http://127.0.0.1:8765/preview/prototype-shortlist.php?variant=A
 */

$_GET['state'] = 'ready';
ob_start();
require __DIR__ . '/public.php';
$page = ob_get_clean();
$inject = '<link rel="stylesheet" href="prototype-shortlist.css"><script src="prototype-shortlist.js" defer></script>';
echo str_replace( '</body>', $inject . '</body>', $page );
