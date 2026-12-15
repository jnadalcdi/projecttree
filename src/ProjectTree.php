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

namespace GlpiPlugin\Projecttree;

use CommonGLPI;
use CommonITILObject;
use Glpi\Application\View\TemplateRenderer;
use Html;
use Project;
use Session;
use Symfony\Component\HttpFoundation\Response;

/**
 * Projects shown as a tree of parents and children.
 *
 * The hierarchy is GLPI's own "parent project" field (glpi_projects.projects_id):
 * the plugin only reads it, it stores nothing.
 */
final class ProjectTree extends CommonGLPI
{
    public static $rightname = 'project';

    /** Paper sizes and orientations offered for the PDF */
    public const PDF_FORMATS      = ['A4', 'A3'];
    public const PDF_ORIENTATIONS = ['L', 'P'];

    /** PDF report cell backgrounds by priority: 5 = very high (red), 4 = high (yellow) */
    private const PDF_PRIORITY_COLORS = [
        5 => '#ff6b6b',
        4 => '#ffe066',
    ];

    public static function getTypeName($nb = 0): string
    {
        return __('Project tree', 'projecttree');
    }

    public static function getIcon(): string
    {
        return 'ti ti-sitemap';
    }

    public static function canView(): bool
    {
        return Project::canView();
    }

    /**
     * Tools > Project tree
     *
     * @return array<string, mixed>|false
     */
    /**
     * Hook post_item_form: on a project form, a marker with the current
     * priority, for the script that adds an empty choice to its dropdown.
     *
     * @param array<string, mixed> $params
     */
    public static function postItemForm(array $params): void
    {
        $item = $params['item'] ?? null;
        if (!$item instanceof Project) {
            return;
        }
        echo '<span hidden data-projecttree-priority="' . (int) ($item->fields['priority'] ?? 3) . '"'
            . ' data-projecttree-priority-empty="' . htmlescape(\Dropdown::EMPTY_VALUE) . '"></span>';
    }

    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    /**
     * "Project tree" tab of a project, only when it has a parent or children.
     *
     * @param int $withtemplate
     */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0): string
    {
        if (
            !$item instanceof Project
            || $withtemplate
            || $item->isNewItem()
            || !self::canView()
        ) {
            return '';
        }

        $has_parent   = (int) ($item->fields['projects_id'] ?? 0) > 0;
        $has_children = countElementsInTable(Project::getTable(), [
            'projects_id' => $item->getID(),
            'is_deleted'  => 0,
        ]) > 0;
        if (!$has_parent && !$has_children) {
            return '';
        }

        return self::createTabEntry(self::getTypeName(), 0, null, self::getIcon());
    }

    /**
     * @param int $tabnum
     * @param int $withtemplate
     */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0): bool
    {
        if (!$item instanceof Project) {
            return false;
        }

        $rows = self::getFamily(self::buildTree(self::getProjects()), $item->getID());
        // The whole family is shown open, with the current project highlighted
        foreach ($rows as &$row) {
            $row['expanded'] = true;
            $row['current']  = $row['id'] === $item->getID();
        }
        unset($row);

        self::render($rows, [
            'compact'     => true,
            'storage_key' => '',
        ]);
        return true;
    }

    /**
     * Full page: every project the user can see, as a tree.
     */
    public static function showPage(): void
    {
        $rows = self::buildTree(self::getProjects());
        // First level open by default (the browser then remembers the user's choice)
        foreach ($rows as &$row) {
            $row['expanded'] = $row['depth'] === 0;
            $row['current']  = false;
        }
        unset($row);

        self::render($rows, [
            'compact'     => false,
            'storage_key' => 'page',
        ]);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array{compact: bool, storage_key: string} $options
     */
    private static function render(array $rows, array $options): void
    {
        TemplateRenderer::getInstance()->display('@projecttree/tree.html.twig', [
            'rows'        => $rows,
            'compact'     => $options['compact'],
            'storage_key' => $options['storage_key'],
            'columns'     => self::getColumns(),
            'list_url'    => Project::getSearchURL(),
            'pdf_url'     => self::getSearchURL() . '?export=pdf',
            // Drag and drop only for who may change projects (each move is checked again)
            'move_url'    => Project::canUpdate() ? self::getAjaxUrl('move.php') : '',
            'can_create'  => Project::canCreate(),
            'create_url'  => Project::getFormURL(),
            'title'       => self::getTypeName(),
        ]);
    }

    /**
     * Columns the user can show or hide (the project name is always shown),
     * in display order: label, shown by default, width weight in the PDF.
     *
     * @return array<string, array{label: string, default: bool, pdf: int}>
     */
    public static function getColumns(): array
    {
        $columns = [
            'code'       => ['label' => __('Code', 'projecttree'), 'default' => true, 'pdf' => 8],
            'type'       => ['label' => __('Type', 'projecttree'), 'default' => false, 'pdf' => 9],
            'state'      => ['label' => __('Status', 'projecttree'), 'default' => true, 'pdf' => 10],
            'priority'   => ['label' => __('Priority', 'projecttree'), 'default' => true, 'pdf' => 8],
            'manager'    => ['label' => __('Manager', 'projecttree'), 'default' => true, 'pdf' => 12],
            'progress'   => ['label' => __('Progress', 'projecttree'), 'default' => true, 'pdf' => 6],
            'start'      => ['label' => __('Planned start', 'projecttree'), 'default' => true, 'pdf' => 8],
            'end'        => ['label' => __('Planned end', 'projecttree'), 'default' => true, 'pdf' => 8],
            'real_start' => ['label' => __('Real start', 'projecttree'), 'default' => false, 'pdf' => 8],
            'real_end'   => ['label' => __('Real end', 'projecttree'), 'default' => false, 'pdf' => 8],
            'date_mod'   => ['label' => __('Last update', 'projecttree'), 'default' => false, 'pdf' => 9],
        ];
        if (Session::isMultiEntitiesMode()) {
            $columns['entity'] = ['label' => __('Entity', 'projecttree'), 'default' => true, 'pdf' => 10];
        }
        return $columns;
    }

    /**
     * URL of an AJAX endpoint of the plugin.
     */
    private static function getAjaxUrl(string $file): string
    {
        /** @var array<string, mixed> $CFG_GLPI */
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/projecttree/ajax/' . $file;
    }

    /**
     * New parent of a project (drag and drop in the tree), through GLPI's
     * own update: rights, history and notifications as in the form.
     *
     * @param int $parent_id 0 = no parent (main project)
     * @return string|null error message, null when done
     */
    public static function moveProject(int $id, int $parent_id): ?string
    {
        /** @var \DBmysql $DB */
        global $DB;

        $project = new Project();
        if (
            !$project->getFromDB($id)
            || !$project->can($id, UPDATE)
            || (int) $project->fields['is_deleted'] === 1
            || (int) ($project->fields['is_template'] ?? 0) === 1
        ) {
            return __('You are not allowed to change this project.', 'projecttree');
        }

        if ($parent_id > 0) {
            $parent = new Project();
            if (
                $parent_id === $id
                || !$parent->getFromDB($parent_id)
                || !$parent->can($parent_id, READ)
                || (int) $parent->fields['is_deleted'] === 1
                || (int) ($parent->fields['is_template'] ?? 0) === 1
            ) {
                return __('The new parent project is not valid.', 'projecttree');
            }

            // No loop: the project must not be an ancestor of its new parent
            $current = $parent_id;
            $seen    = [];
            while ($current > 0 && !isset($seen[$current])) {
                if ($current === $id) {
                    return __('A project cannot be moved inside one of its own subprojects.', 'projecttree');
                }
                $seen[$current] = true;
                $row            = $DB->request([
                    'SELECT' => ['projects_id'],
                    'FROM'   => Project::getTable(),
                    'WHERE'  => ['id' => $current],
                ])->current();
                $current = (int) ($row['projects_id'] ?? 0);
            }
        }

        if ((int) $project->fields['projects_id'] === $parent_id) {
            return null; // already there
        }

        return $project->update(['id' => $id, 'projects_id' => $parent_id])
            ? null
            : __('The change could not be saved.', 'projecttree');
    }

    /**
     * PDF report of the tree.
     *
     * @param list<int>|null $ids projects to print (what the user sees on
     *                            screen), null for the whole tree. Only
     *                            projects the user may see are printed.
     * @param list<string>|null $columns columns shown on screen, null for the default ones
     */
    public static function getPdfResponse(?array $ids, string $format, string $orientation, ?array $columns = null): Response
    {
        $format      = in_array($format, self::PDF_FORMATS, true) ? $format : 'A4';
        $orientation = in_array($orientation, self::PDF_ORIENTATIONS, true) ? $orientation : 'L';

        $all   = self::buildTree(self::getProjects());
        $total = count($all);
        $rows  = $all;
        if ($ids !== null) {
            $wanted = array_flip($ids);
            $rows   = array_values(array_filter($all, static fn(array $row): bool => isset($wanted[$row['id']])));
        }

        $title = self::getTypeName();
        $pdf   = new TreePdf(
            [
                'orientation' => $orientation,
                'format'      => $format,
                'font_size'   => $format === 'A3' ? 9 : ($orientation === 'L' ? 8 : 7),
                'font'        => $_SESSION['glpipdffont'] ?? 'helvetica',
            ],
            count($rows),
            $title,
        );
        [$intro, $blocks] = self::getPdfHtml($rows, $total, $ids !== null, $columns);
        $pdf->writeHTML($intro, true, false, true);

        // One block per main project with its whole branch, kept whole: one
        // that does not fit in what is left of the page starts the next one
        // (unless it is already at the top: longer than a page, it has to be
        // split). A space between blocks.
        $margins = $pdf->getMargins();
        $last    = count($blocks) - 1;
        foreach ($blocks as $index => $block) {
            if ($pdf->GetY() > $margins['top'] + 1 && !$pdf->fitsOnPage($block)) {
                $pdf->AddPage();
            }
            $pdf->writeHTML($block, true, false, true);
            $pdf->forgetTableHeader();
            // Space before the next block, only if it does not open a page by itself
            if ($index < $last && $pdf->GetY() + 4 < $pdf->getPageHeight() - $margins['bottom']) {
                $pdf->Ln(4);
            }
        }

        $filename = sprintf('project-tree-%s-%s.pdf', date('Y-m-d'), strtolower($format . $orientation));

        return new Response($pdf->Output($filename, 'S'), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
            'Cache-Control'       => 'no-store',
        ]);
    }

    /**
     * Table of the PDF (TCPDF HTML: inline styles, no CSS classes).
     *
     * @param list<array<string, mixed>> $rows
     * @param list<string>|null $wanted columns to print, null for the default ones
     * @return array{0: string, 1: list<string>} intro, then one table per main
     *                                          project with its branch
     */
    private static function getPdfHtml(array $rows, int $total, bool $is_selection, ?array $wanted = null): array
    {
        $e = static fn(mixed $text): string => htmlescape((string) $text);

        $html = '<p>' . $e(sprintf(__('Printed on %s', 'projecttree'), Html::convDateTime(date('Y-m-d H:i:s'))));
        if ($is_selection) {
            $html .= '<br>' . $e(sprintf(
                __('Selection: %1$d of %2$d projects (search, hidden finished and folded branches as on screen)', 'projecttree'),
                count($rows),
                $total,
            ));
        }
        $html .= '</p>';

        if ($rows === []) {
            return [$html . '<p>' . $e(__('No project to show', 'projecttree')) . '</p>', []];
        }

        // Columns as on screen (known ones only, in the usual order)
        $columns = array_filter(
            self::getColumns(),
            static fn(array $column, string $key): bool => $wanted === null ? $column['default'] : in_array($key, $wanted, true),
            ARRAY_FILTER_USE_BOTH,
        );

        // Widths in % of the page: the project name keeps at least 30 %
        $sum   = array_sum(array_column($columns, 'pdf'));
        $scale = $sum > 70 ? 70 / $sum : 1;
        $width = [];
        foreach ($columns as $key => $column) {
            $width[$key] = (int) floor($column['pdf'] * $scale);
        }
        $name_width = 100 - array_sum($width);

        // Same header on every block (and repeated if a block is split)
        $head = '<table border="1" cellpadding="3" cellspacing="0" style="border-color:#c8cdd3;">'
            . '<thead><tr style="background-color:#dee2e6;font-weight:bold;">'
            . '<th width="' . $name_width . '%">' . $e(__('Project', 'projecttree')) . '</th>';
        foreach ($columns as $key => $column) {
            $head .= '<th width="' . $width[$key] . '%">' . $e($column['label']) . '</th>';
        }
        $head .= '</tr></thead><tbody>';

        // Rows grouped by main project (a block starts at each depth 0 row)
        $groups = [];
        foreach ($rows as $row) {
            if ($groups === [] || (int) $row['depth'] === 0) {
                $groups[] = [];
            }
            $groups[array_key_last($groups)][] = $row;
        }

        $blocks = [];
        foreach ($groups as $group) {
            $blocks[] = $head . self::getPdfRows($group, $columns, $width, $name_width) . '</tbody></table>';
        }

        return [$html, $blocks];
    }

    /**
     * Rows of a block of the PDF table.
     *
     * @param list<array<string, mixed>> $rows
     * @param array<string, array{label: string, default: bool, pdf: int}> $columns
     * @param array<string, int> $width
     */
    private static function getPdfRows(array $rows, array $columns, array $width, int $name_width): string
    {
        $e    = static fn(mixed $text): string => htmlescape((string) $text);
        $html = '';
        foreach ($rows as $row) {
            $depth = (int) $row['depth'];
            // Indentation and a marker for subprojects; parents in bold, roots shaded
            $name = str_repeat('&nbsp;', 5 * $depth) . ($depth > 0 ? '&gt;&nbsp;' : '');
            if ((int) $row['children'] > 0) {
                $name .= '<b>' . $e($row['name']) . '</b> <span style="color:#667382;">(' . (int) $row['descendants'] . ')</span>';
            } else {
                $name .= $e($row['name']);
            }

            $style = $depth === 0 ? ' style="background-color:#f1f3f5;"' : '';
            // No nobr="true" on rows: TCPDF would open transactions of its own for them
            $html .= '<tr' . $style . '>';
            $html .= '<td width="' . $name_width . '%">' . $name . '</td>';
            foreach (array_keys($columns) as $key) {
                $align = $key === 'progress' ? ' align="right"' : '';
                $bg = $key === 'priority' && $row['priority'] !== ''
                    ? (self::PDF_PRIORITY_COLORS[$row['priority_level'] ?? 0] ?? '')
                    : '';
                $bg = $bg !== '' ? ' bgcolor="' . $bg . '"' : '';
                $html .= '<td width="' . $width[$key] . '%"' . $align . $bg . '>' . self::getPdfCell($row, $key) . '</td>';
            }
            $html .= '</tr>';
        }

        return $html;
    }

    /**
     * One cell of the PDF table, as HTML.
     *
     * @param array<string, mixed> $row
     */
    private static function getPdfCell(array $row, string $key): string
    {
        $text = htmlescape($key === 'progress' ? $row['percent'] . '%' : (string) ($row[$key] ?? ''));

        if ($key === 'state' && $text !== '' && $row['state_color'] !== '') {
            // Colour swatch: a shaded span (a round dot is not in the core PDF fonts)
            return '<span style="background-color:' . $row['state_color'] . ';">&nbsp;&nbsp;&nbsp;</span>&nbsp;' . $text;
        }
        if ($key === 'end' && $row['is_late']) {
            return '<span style="color:#d63939;font-weight:bold;">' . $text . '</span>';
        }
        return $text;
    }

    /**
     * Projects the current user may see, in the active entities, by name.
     *
     * @return list<array<string, mixed>>
     */
    public static function getProjects(): array
    {
        /** @var \DBmysql $DB */
        global $DB;

        $table  = Project::getTable();
        $states = 'glpi_projectstates';

        $criteria = [
            'SELECT'    => [
                "$table.id",
                "$table.name",
                "$table.code",
                "$table.projects_id",
                "$table.entities_id",
                "$table.percent_done",
                "$table.priority",
                "$table.plan_start_date",
                "$table.plan_end_date",
                "$table.users_id",
                "$table.real_start_date",
                "$table.real_end_date",
                "$table.date_mod",
                "$states.name AS state_name",
                "$states.color AS state_color",
                "$states.is_finished AS is_finished",
                'glpi_projecttypes.name AS type_name',
            ],
            'DISTINCT'  => true,
            'FROM'      => $table,
            'LEFT JOIN' => [
                $states => [
                    'ON' => [
                        $states => 'id',
                        $table  => 'projectstates_id',
                    ],
                ],
                'glpi_projecttypes' => [
                    'ON' => [
                        'glpi_projecttypes' => 'id',
                        $table              => 'projecttypes_id',
                    ],
                ],
            ],
            'WHERE'     => [
                "$table.is_deleted"  => 0,
                "$table.is_template" => 0,
                getEntitiesRestrictCriteria($table, '', '', true),
            ],
            'ORDER'     => ["$table.name ASC", "$table.id ASC"],
        ];

        // Same visibility as the project list: everything with "see all",
        // otherwise the projects the user manages or is in the team of
        $visibility = Project::getVisibilityCriteria();
        if (!empty($visibility['LEFT JOIN'])) {
            $criteria['LEFT JOIN'] += $visibility['LEFT JOIN'];
        }
        if (!empty($visibility['WHERE'])) {
            $criteria['WHERE'][] = $visibility['WHERE'];
        }

        $projects = [];
        foreach ($DB->request($criteria) as $data) {
            $projects[] = $data;
        }
        return $projects;
    }

    /**
     * Rows in tree order (depth first, siblings by name), each with its depth
     * and its parent in the tree. A project whose parent is not visible, or
     * is part of a loop, is shown as a root.
     *
     * @param list<array<string, mixed>> $projects as from getProjects()
     * @return list<array<string, mixed>>
     */
    public static function buildTree(array $projects): array
    {
        $by_id = [];
        foreach ($projects as $project) {
            $by_id[(int) $project['id']] = $project;
        }

        $children = [];
        $roots    = [];
        foreach ($by_id as $id => $project) {
            $parent = (int) ($project['projects_id'] ?? 0);
            if ($parent > 0 && $parent !== $id && isset($by_id[$parent])) {
                $children[$parent][] = $id;
            } else {
                $roots[] = $id;
            }
        }

        $managers = self::getUserNames(array_column($projects, 'users_id'));
        $entities = [];
        $rows     = [];
        $visited  = [];

        $walk = function (int $id, int $depth, int $parent) use (&$walk, &$rows, &$visited, &$entities, $by_id, $children, $managers): int {
            $visited[$id] = true;
            $index        = count($rows);
            $rows[]       = self::formatRow($by_id[$id], $depth, $parent, $managers, $entities);

            $direct      = 0;
            $descendants = 0;
            foreach ($children[$id] ?? [] as $child) {
                if (!isset($visited[$child])) {
                    $direct++;
                    $descendants += 1 + $walk($child, $depth + 1, $id);
                }
            }
            $rows[$index]['children']    = $direct;
            $rows[$index]['descendants'] = $descendants;
            return $descendants;
        };

        foreach ($roots as $id) {
            $walk($id, 0, 0);
        }
        // Projects in a parent loop (no root above them): shown from the first one
        foreach (array_keys($by_id) as $id) {
            if (!isset($visited[$id])) {
                $walk($id, 0, 0);
            }
        }

        return $rows;
    }

    /**
     * The subtree of the topmost visible ancestor of a project.
     *
     * @param list<array<string, mixed>> $rows as from buildTree()
     * @return list<array<string, mixed>>
     */
    public static function getFamily(array $rows, int $project_id): array
    {
        $parents = [];
        $index   = [];
        foreach ($rows as $i => $row) {
            $parents[$row['id']] = $row['parent'];
            $index[$row['id']]   = $i;
        }
        if (!isset($index[$project_id])) {
            return [];
        }

        $root = $project_id;
        $seen = [];
        while ($parents[$root] > 0 && !isset($seen[$root])) {
            $seen[$root] = true;
            $root        = $parents[$root];
        }

        // Rows are depth first: the subtree is the root and the rows after it
        // that are deeper than it
        $start  = $index[$root];
        $family = [$rows[$start]];
        for ($i = $start + 1, $n = count($rows); $i < $n && $rows[$i]['depth'] > $rows[$start]['depth']; $i++) {
            $family[] = $rows[$i];
        }
        return $family;
    }

    /**
     * @param array<string, mixed> $project
     * @param array<int, string> $managers
     * @param array<int, string> $entities cache of entity names
     * @return array<string, mixed>
     */
    private static function formatRow(array $project, int $depth, int $parent, array $managers, array &$entities): array
    {
        $id          = (int) $project['id'];
        $priority    = (int) ($project['priority'] ?? 0);
        $percent     = max(0, min(100, (int) ($project['percent_done'] ?? 0)));
        $is_finished = (bool) ($project['is_finished'] ?? false);
        $end         = $project['plan_end_date'] ?? null;
        $entity_id   = (int) ($project['entities_id'] ?? 0);

        if (!isset($entities[$entity_id])) {
            $entities[$entity_id] = (string) \Dropdown::getDropdownName('glpi_entities', $entity_id);
        }

        $name    = trim((string) ($project['name'] ?? ''));
        $manager = $managers[(int) ($project['users_id'] ?? 0)] ?? '';

        return [
            'id'             => $id,
            'parent'         => $parent,
            'depth'          => $depth,
            'name'           => $name !== '' ? $name : sprintf(__('%1$s (%2$s)'), __('Without name'), $id),
            'code'           => (string) ($project['code'] ?? ''),
            'url'            => Project::getFormURLWithID($id),
            'state'          => (string) ($project['state_name'] ?? ''),
            'state_color'    => self::safeColor($project['state_color'] ?? null),
            'is_finished'    => $is_finished,
            'percent'        => $percent,
            'priority'       => $priority > 0 ? (string) CommonITILObject::getPriorityName($priority) : '',
            'priority_level' => $priority,
            'priority_color' => self::safeColor($_SESSION['glpipriority_' . $priority] ?? null),
            'manager'        => $manager,
            'start'          => Html::convDate($project['plan_start_date'] ?? null) ?? '',
            'end'            => Html::convDate($end) ?? '',
            'is_late'        => !$is_finished && $percent < 100 && is_string($end) && $end !== '' && strtotime($end) < time(),
            'entity'         => $entities[$entity_id],
            'type'           => (string) ($project['type_name'] ?? ''),
            'real_start'     => Html::convDate($project['real_start_date'] ?? null) ?? '',
            'real_end'       => Html::convDate($project['real_end_date'] ?? null) ?? '',
            'date_mod'       => Html::convDateTime($project['date_mod'] ?? null) ?? '',
            'children'       => 0,
            'descendants'    => 0,
        ];
    }

    /**
     * Display names of users, by id.
     *
     * @param array<mixed> $ids
     * @return array<int, string>
     */
    private static function getUserNames(array $ids): array
    {
        /** @var \DBmysql $DB */
        global $DB;

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $names = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'realname', 'firstname'],
                'FROM'   => 'glpi_users',
                'WHERE'  => ['id' => $ids],
            ]) as $user
        ) {
            // First name, then last name
            $full = trim(((string) ($user['firstname'] ?? '')) . ' ' . ((string) ($user['realname'] ?? '')));
            $names[(int) $user['id']] = $full !== '' ? $full : (string) ($user['name'] ?? '');
        }
        return $names;
    }

    /**
     * A CSS colour safe to put in a style attribute (#rgb, #rrggbb, #rrggbbaa), or ''.
     */
    private static function safeColor(mixed $color): string
    {
        return is_string($color) && preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $color) === 1
            ? $color
            : '';
    }
}
