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
use Symfony\Component\HttpFoundation\JsonResponse;

// Drag and drop in the tree: new parent project of a project (0 = no parent).
// POST only; GLPI checks the CSRF token sent in the X-Glpi-Csrf-Token header.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return new JsonResponse(['error' => 'Method not allowed'], 405, ['Allow' => 'POST']);
}

if (!ProjectTree::canView()) {
    throw new AccessDeniedHttpException();
}

$id     = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$parent = filter_var($_POST['parent'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
if ($id === false || $parent === false) {
    return new JsonResponse(['error' => __('The new parent project is not valid.', 'projecttree')], 422);
}

$error = ProjectTree::moveProject($id, $parent);

return $error === null
    ? new JsonResponse(['ok' => true])
    : new JsonResponse(['error' => $error], 422);
