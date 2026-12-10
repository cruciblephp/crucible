<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

/*
 * The third report question, after probe 22's "which elements" and probe
 * 23's "which numbers": is it the same document. Each element, in
 * document order, with every attribute and its text, as the reader of
 * the file gets it.
 *
 * The first two could not see what this one found. Probe 23 compares
 * numbers with formatting set aside and probe 22 compares names, so a
 * CRAP index printed 4.13 where the incumbent prints 4.12, every package
 * of an OpenClover document carrying the project's totals, a method's
 * signature without its parameters and a method counted covered at half
 * its lines all passed both, over a fixture of one class in no
 * namespace. This fixture has two namespaces, the parameter shapes and
 * methods run in part.
 *
 *     php -d xdebug.mode=coverage conformance/probes/31-report-documents/compare.php
 *
 * What differs between two runs of the same code is replaced before the
 * comparison: the generation time and the fixture's absolute path.
 * Indentation and attribute order are not the reader's business; values
 * and element order are.
 *
 * Exits non-zero when the divergence differs from what is recorded
 * below, in either direction.
 */

/** Per format, the option both engines take. */
const DOCUMENTS = [
    'clover'     => '--coverage-clover',
    'openclover' => '--coverage-openclover',
    'crap4j'     => '--coverage-crap4j',
];

/**
 * Lines one engine writes and the other does not, each with the reason
 * it is a decision rather than a defect.
 */
const RECORDED = [
    'openclover > coverage clover="14.5.2" generated="T"' => "the incumbent's coverage library names its own version here; Crucible is not that library",
    'openclover < coverage clover="3.2.0" generated="T"'  => "Crucible's line for the same attribute: the OpenClover format version, never a release of PHPUnit's library",
];
