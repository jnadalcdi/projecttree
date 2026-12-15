<?php

/**
 * -------------------------------------------------------------------------
 * Project Tree plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * MIT License
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to deal
 * in the Software without restriction, including without limitation the rights
 * to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in all
 * copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 * OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
 * SOFTWARE.
 * -------------------------------------------------------------------------
 * @copyright Copyright (C) 2026 by the Project Tree plugin team.
 * @license   MIT https://opensource.org/licenses/mit-license.php
 * @link      https://github.com/jnadalcdi/projecttree
 * -------------------------------------------------------------------------
 */

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Projecttree\ProjectTree;

// Tools > Project tree
if (!ProjectTree::canView()) {
    throw new AccessDeniedHttpException();
}

// PDF report: ?export=pdf[&ids=1,2,3][&cols=code,state,...][&format=A4|A3][&orientation=L|P]
// ids = the projects seen on screen; checked again against what the user may see
if (($_GET['export'] ?? '') === 'pdf') {
    $ids = null;
    if (isset($_GET['ids']) && is_string($_GET['ids'])) {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', explode(',', $_GET['ids'])),
            static fn(int $id): bool => $id > 0,
        )));
    }

    // Columns shown on screen (unknown names are ignored)
    $columns = isset($_GET['cols']) && is_string($_GET['cols'])
        ? array_values(array_filter(explode(',', $_GET['cols']), static fn(string $col): bool => $col !== ''))
        : null;

    return ProjectTree::getPdfResponse(
        $ids,
        is_string($_GET['format'] ?? null) ? $_GET['format'] : 'A4',
        is_string($_GET['orientation'] ?? null) ? $_GET['orientation'] : 'L',
        $columns,
    );
}

Html::header(ProjectTree::getTypeName(), '', 'tools', ProjectTree::class);
ProjectTree::showPage();
Html::footer();
