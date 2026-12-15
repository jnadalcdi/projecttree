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

use Glpi\Plugin\Hooks;
use GlpiPlugin\Projecttree\ProjectTree;

/** @phpstan-ignore theCodingMachineSafe.function (safe to assume this isn't already defined) */
define('PLUGIN_PROJECTTREE_VERSION', '0.6.2');

// Minimal GLPI version, inclusive
/** @phpstan-ignore theCodingMachineSafe.function (safe to assume this isn't already defined) */
define('PLUGIN_PROJECTTREE_MIN_GLPI_VERSION', '11.0.0');

// Maximum GLPI version, exclusive
/** @phpstan-ignore theCodingMachineSafe.function (safe to assume this isn't already defined) */
define('PLUGIN_PROJECTTREE_MAX_GLPI_VERSION', '11.0.99');

/**
 * Init hooks of the plugin.
 * REQUIRED
 */
function plugin_init_projecttree(): void
{
    /** @var array<string, array<string, mixed>> $PLUGIN_HOOKS */
    global $PLUGIN_HOOKS;

    // "Project tree" tab on the project form (its whole family: parents and children)
    Plugin::registerClass(ProjectTree::class, ['addtabon' => Project::class]);

    // Tools > Project tree
    if (ProjectTree::canView()) {
        $PLUGIN_HOOKS['menu_toadd']['projecttree'] = ['tools' => ProjectTree::class];
    }

    // Static files instead of inline scripts: CSP compliant on every GLPI 11.0.x.
    // The script also adds a "Tree view" button to the standard project list.
    $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['projecttree'] = ['js/projecttree.js'];
    $PLUGIN_HOOKS[Hooks::ADD_CSS]['projecttree']        = ['css/projecttree.css'];

    // Project form: an empty choice in the priority dropdown (the script adds it)
    $PLUGIN_HOOKS[Hooks::POST_ITEM_FORM]['projecttree'] = [ProjectTree::class, 'postItemForm'];
}

/**
 * Get the name and the version of the plugin
 * REQUIRED
 *
 * @return array{
 *      name: string,
 *      version: string,
 *      author: string,
 *      license: string,
 *      csp_compliant: bool,
 *      homepage: string,
 *      requirements: array{
 *          glpi: array{
 *              min: string,
 *              max: string,
 *          }
 *      }
 * }
 */
function plugin_version_projecttree(): array
{
    return [
        'name'           => 'Project Tree',
        'version'        => PLUGIN_PROJECTTREE_VERSION,
        'author'         => 'Javier Nadal',
        'license'        => 'MIT',
        'csp_compliant'  => true,
        'homepage'       => 'https://github.com/jnadalcdi/projecttree',
        'requirements'   => [
            'glpi' => [
                'min' => PLUGIN_PROJECTTREE_MIN_GLPI_VERSION,
                'max' => PLUGIN_PROJECTTREE_MAX_GLPI_VERSION,
            ],
        ],
    ];
}

/**
 * Check pre-requisites before install
 * OPTIONAL
 */
function plugin_projecttree_check_prerequisites(): bool
{
    return true;
}

/**
 * Check configuration process
 * OPTIONAL
 *
 * @param bool $verbose Whether to display message on failure. Defaults to false.
 */
function plugin_projecttree_check_config(bool $verbose = false): bool
{
    return true;
}
