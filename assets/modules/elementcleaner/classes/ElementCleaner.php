<?php
/**
 * ElementCleaner - reads, deletes, backs up and restores the elements
 *
 * @author  Nicola Lambathakis http://www.tattoocms.it/
 * @license GPL
 */
class ElementCleaner
{
    /**
     * table, name column, permission, edit action, system events, type in
     * site_module_depobj, has the "disabled" column
     */
    public static $types = array(
        'templates' => array('table' => 'site_templates', 'name' => 'templatename', 'perm' => 'delete_template', 'edit' => 16, 'event' => 'TempFormDelete', 'dep' => 50, 'disabled' => false),
        'tvs'       => array('table' => 'site_tmplvars', 'name' => 'name', 'perm' => 'delete_template', 'edit' => 301, 'event' => 'TVFormDelete', 'dep' => 60, 'disabled' => false),
        'chunks'    => array('table' => 'site_htmlsnippets', 'name' => 'name', 'perm' => 'delete_chunk', 'edit' => 78, 'event' => 'ChunkFormDelete', 'dep' => 10, 'disabled' => true),
        'snippets'  => array('table' => 'site_snippets', 'name' => 'name', 'perm' => 'delete_snippet', 'edit' => 22, 'event' => 'SnipFormDelete', 'dep' => 40, 'disabled' => true),
        'plugins'   => array('table' => 'site_plugins', 'name' => 'name', 'perm' => 'delete_plugin', 'edit' => 102, 'event' => 'PluginFormDelete', 'dep' => 30, 'disabled' => true),
        'modules'   => array('table' => 'site_modules', 'name' => 'name', 'perm' => 'delete_module', 'edit' => 108, 'event' => 'ModFormDelete', 'dep' => 0, 'disabled' => true),
    );

    /** rows removed with an element: table => column with its id */
    private static $related = array(
        'templates' => array('site_tmplvar_templates' => 'templateid'),
        'tvs'       => array('site_tmplvar_templates' => 'tmplvarid', 'site_tmplvar_contentvalues' => 'tmplvarid', 'site_tmplvar_access' => 'tmplvarid', 'user_role_vars' => 'tmplvarid', 'user_values' => 'tmplvarid'),
        'chunks'    => array(),
        'snippets'  => array(),
        'plugins'   => array('site_plugin_events' => 'pluginid'),
        'modules'   => array('site_module_depobj' => 'module', 'site_module_access' => 'module', 'site_module_roles' => 'module'),
    );

    private $modx;
    private $moduleId;
    private $columns = array();

    public function __construct($modx, $moduleId)
    {
        $this->modx = $modx;
        $this->moduleId = (int)$moduleId;
    }

    // ------------------------------------------------------------- database

    public function isEvo3()
    {
        return defined('EVO_CORE_PATH');
    }

    public function rows($fields, $table, $where = '', $order = '', $limit = '')
    {
        $db = $this->modx->db;
        return $db->makeArray($db->select($fields, $this->modx->getFullTableName($table), $where, $order, $limit));
    }

    /**
     * Columns of a table, empty when the table is not in this version.
     */
    public function columns($table)
    {
        if (!isset($this->columns[$table])) {
            $cols = array();
            if ($this->isEvo3()) {
                $schema = '\Illuminate\Support\Facades\Schema';
                if ($schema::hasTable($table)) {
                    $cols = $schema::getColumnListing($table);
                }
            } elseif (!in_array($table, array('user_role_vars', 'user_values', 'site_module_roles'), true)) {
                $db = $this->modx->db;
                foreach ($db->makeArray($db->query('SHOW COLUMNS FROM ' . $this->modx->getFullTableName($table))) as $row) {
                    $cols[] = $row['Field'];
                }
            }
            $this->columns[$table] = $cols;
        }
        return $this->columns[$table];
    }

    /**
     * Adds rows as they are (NULL included), skipping the columns this site has not.
     */
    private function insert($table, array $rows)
    {
        $cols = array_flip($this->columns($table));
        foreach ($rows as $i => $row) {
            $rows[$i] = array_intersect_key($row, $cols);
        }
        foreach (array_chunk($rows, 50) as $chunk) {
            if ($this->isEvo3()) {
                $facade = '\Illuminate\Support\Facades\DB';
                $facade::table($table)->insert($chunk);
                continue;
            }
            $values = array();
            foreach ($chunk as $row) {
                $v = array();
                foreach ($row as $value) {
                    $v[] = $value === null ? 'NULL' : "'" . $this->modx->db->escape($value) . "'";
                }
                $values[] = '(' . implode(',', $v) . ')';
            }
            $this->modx->db->query('INSERT INTO ' . $this->modx->getFullTableName($table)
                . ' (`' . implode('`,`', array_keys($chunk[0])) . '`) VALUES ' . implode(',', $values));
        }
    }

    private static function in($column, array $ids)
    {
        return $column . ' IN (' . implode(',', array_map('intval', $ids)) . ')';
    }

    // ------------------------------------------------------------- lists

    public function can($type)
    {
        return (bool)$this->modx->hasPermission(self::$types[$type]['perm']);
    }

    /**
     * Types the user can delete.
     */
    public function allowedTypes()
    {
        return array_values(array_filter(array_keys(self::$types), array($this, 'can')));
    }

    public function categories()
    {
        $list = array();
        foreach ($this->rows('id,category', 'categories', '', 'category') as $row) {
            $list[(int)$row['id']] = $row['category'];
        }
        return $list;
    }

    /**
     * Elements by type and id. "blocked" is the language key of the reason
     * when an element cannot be deleted.
     */
    public function elements(array $types)
    {
        $list = array();
        $admin = isset($_SESSION['mgrRole']) && (int)$_SESSION['mgrRole'] === 1;
        $default = (int)ec_cfg($this->modx, 'default_template', 0);
        $docs = array();
        if (in_array('templates', $types, true)) {
            foreach ($this->modx->db->makeArray($this->modx->db->query('SELECT template, COUNT(id) AS n FROM '
                . $this->modx->getFullTableName('site_content') . ' WHERE deleted=0 GROUP BY template')) as $row) {
                $docs[(int)$row['template']] = (int)$row['n'];
            }
        }
        foreach ($types as $type) {
            $def = self::$types[$type];
            $list[$type] = array();
            $fields = 'id,' . $def['name'] . ',description,category,locked,createdon,editedon'
                . ($def['disabled'] ? ',disabled' : '') . ($type === 'tvs' ? ',caption' : '');
            foreach ($this->rows($fields, $def['table'], '', $def['name']) as $row) {
                $id = (int)$row['id'];
                $el = array(
                    'id'          => $id,
                    'name'        => (string)$row[$def['name']],
                    'description' => trim(($type === 'tvs' ? $row['caption'] . ' ' : '') . $row['description']),
                    'category'    => (int)$row['category'],
                    'disabled'    => $def['disabled'] ? (int)$row['disabled'] : null,
                    'date'        => max((int)$row['createdon'], (int)$row['editedon']),
                    'docs'        => isset($docs[$id]) && $type === 'templates' ? $docs[$id] : 0,
                    'blocked'     => '',
                );
                if ($type === 'templates' && $id === $default) {
                    $el['blocked'] = 'blocked_default';
                } elseif ($el['docs']) {
                    $el['blocked'] = 'blocked_docs';
                } elseif ($type === 'modules' && $id === $this->moduleId) {
                    $el['blocked'] = 'blocked_self';
                } elseif ((int)$row['locked'] && !$admin) {
                    $el['blocked'] = 'blocked_locked';
                }
                $list[$type][$id] = $el;
            }
        }
        return $list;
    }

    /**
     * Ids of the categories without elements of any type.
     */
    public function emptyCategories()
    {
        $used = array();
        foreach (self::$types as $def) {
            foreach ($this->modx->db->makeArray($this->modx->db->query('SELECT DISTINCT category FROM '
                . $this->modx->getFullTableName($def['table']))) as $row) {
                $used[(int)$row['category']] = true;
            }
        }
        return array_values(array_filter(array_keys($this->categories()), function ($id) use ($used) {
            return !isset($used[$id]);
        }));
    }

    public function canCategories()
    {
        foreach (array('save_plugin', 'save_snippet', 'save_template', 'save_module') as $perm) {
            if ($this->modx->hasPermission($perm)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Number of documents with a value, by TV.
     */
    public function tvValues(array $ids)
    {
        $list = array();
        if (count($ids)) {
            foreach ($this->modx->db->makeArray($this->modx->db->query('SELECT tmplvarid, COUNT(id) AS n FROM '
                . $this->modx->getFullTableName('site_tmplvar_contentvalues') . ' WHERE ' . self::in('tmplvarid', $ids) . ' GROUP BY tmplvarid')) as $row) {
                $list[(int)$row['tmplvarid']] = (int)$row['n'];
            }
        }
        return $list;
    }

    /**
     * Selection checked again on the server: existing, allowed, not blocked.
     */
    public function deletable(array $sel, array $elements)
    {
        $ok = array();
        foreach ($sel as $type => $ids) {
            foreach ($ids as $id) {
                if (isset($elements[$type][$id]) && $elements[$type][$id]['blocked'] === '') {
                    $ok[$type][$id] = $id;
                }
            }
        }
        return $ok;
    }

    // ------------------------------------------------------------- delete

    /**
     * Conditions of the rows linked to the selected elements, by table.
     */
    private function relatedWhere(array $sel)
    {
        $where = array();
        foreach ($sel as $type => $ids) {
            foreach (self::$related[$type] as $table => $column) {
                $where[$table][] = self::in($column, $ids);
            }
            // dependencies of the modules on the deleted element
            if (self::$types[$type]['dep']) {
                $where['site_module_depobj'][] = '(type=' . self::$types[$type]['dep'] . ' AND ' . self::in('resource', $ids) . ')';
            }
        }
        foreach ($where as $table => $list) {
            if (!count($this->columns($table))) {
                unset($where[$table]);
            } else {
                $where[$table] = implode(' OR ', $list);
            }
        }
        return $where;
    }

    /**
     * Deletes the elements like the manager does: same events, same linked rows.
     */
    public function delete(array $sel)
    {
        $count = 0;
        foreach ($sel as $type => $ids) {
            $def = self::$types[$type];
            $names = $this->chunkStore() && $type === 'chunks' ? $this->rows('id,name', $def['table'], self::in('id', $ids)) : array();
            foreach ($ids as $id) {
                $this->modx->invokeEvent('OnBefore' . $def['event'], array('id' => $id));
            }
            foreach ($names as $row) {
                $this->chunkStore()->forget((string)$row['name']);
            }
            $this->modx->db->delete($this->modx->getFullTableName($def['table']), self::in('id', $ids));
            foreach ($this->relatedWhere(array($type => $ids)) as $table => $where) {
                $this->modx->db->delete($this->modx->getFullTableName($table), $where);
            }
            foreach ($ids as $id) {
                $this->modx->invokeEvent('On' . $def['event'], array('id' => $id));
            }
            $count += count($ids);
        }
        return $count;
    }

    /**
     * Deletes the given categories, only those really empty. Returns the names.
     */
    public function deleteCategories(array $ids)
    {
        $ids = array_intersect($ids, $this->emptyCategories());
        if (!count($ids) || !$this->canCategories()) {
            return array();
        }
        $names = array_intersect_key($this->categories(), array_flip($ids));
        $this->modx->db->delete($this->modx->getFullTableName('categories'), self::in('id', $ids));
        return $names;
    }

    /**
     * Evo 3.5.8+ keeps the code of the chunks in files of views/chunks/.
     */
    public function chunkStore()
    {
        $class = '\EvolutionCMS\Support\ChunkFileStore';
        return class_exists($class) ? $class::make() : null;
    }

    // ------------------------------------------------------------- backup

    /**
     * Everything needed to put the elements back.
     */
    public function backupData(array $sel, array $categoryIds)
    {
        $data = array(
            'format' => 'elementcleaner-1', 'date' => time(), 'user' => (string)$this->modx->getLoginUserName(),
            'elements' => array(), 'related' => array(), 'categories' => array(), 'chunk_files' => array(),
        );
        foreach ($sel as $type => $ids) {
            $data['elements'][$type] = $this->rows('*', self::$types[$type]['table'], self::in('id', $ids));
            foreach ($data['elements'][$type] as $row) {
                $categoryIds[] = (int)$row['category'];
            }
            if ($type === 'chunks' && $this->chunkStore()) {
                foreach ($data['elements'][$type] as $row) {
                    foreach ($this->chunkStore()->existing((string)$row['name']) as $ext => $path) {
                        $data['chunk_files'][$row['name']][$ext] = (string)file_get_contents($path);
                    }
                }
            }
        }
        foreach ($this->relatedWhere($sel) as $table => $where) {
            $data['related'][$table] = $this->rows('*', $table, $where);
        }
        $categoryIds = array_filter(array_unique(array_map('intval', $categoryIds)));
        if (count($categoryIds)) {
            $data['categories'] = $this->rows('*', 'categories', self::in('id', $categoryIds));
        }
        return $data;
    }

    /**
     * Puts the elements of a backup back with their ids. Nothing on the site
     * is overwritten: an element whose id or name is taken is skipped.
     *
     * @return array restored (type => names), skipped (names)
     */
    public function restore(array $data)
    {
        $result = array('restored' => array(), 'skipped' => array());
        $catMap = array(0 => 0);
        $cats = $this->categories();
        foreach ($data['categories'] as $row) {
            $id = (int)$row['id'];
            if (isset($cats[$id]) && $cats[$id] === $row['category']) {
                $catMap[$id] = $id;
                continue;
            }
            $same = array_search($row['category'], $cats, true);
            if ($same !== false) {
                $catMap[$id] = $same;
                continue;
            }
            if (isset($cats[$id])) {
                unset($row['id']);
            }
            $this->insert('categories', array($row));
            $cats = $this->categories();
            $catMap[$id] = (int)array_search($row['category'], $cats, true);
        }

        $done = array();
        foreach (self::$types as $type => $def) {
            if (empty($data['elements'][$type]) || !$this->can($type)) {
                continue;
            }
            $ids = $names = array();
            foreach ($this->rows('id,' . $def['name'], $def['table']) as $row) {
                $ids[(int)$row['id']] = true;
                $names[(string)$row[$def['name']]] = true;
            }
            foreach ($data['elements'][$type] as $row) {
                $id = (int)$row['id'];
                $name = (string)$row[$def['name']];
                if (isset($ids[$id]) || isset($names[$name])) {
                    $result['skipped'][] = $name;
                    continue;
                }
                $cat = (int)$row['category'];
                $row['category'] = isset($catMap[$cat]) ? $catMap[$cat] : 0;
                $this->insert($def['table'], array($row));
                $done[$type][$id] = true;
                $result['restored'][$type][] = $name;
                if ($type === 'chunks' && isset($data['chunk_files'][$name]) && $this->chunkStore()) {
                    foreach ($data['chunk_files'][$name] as $ext => $content) {
                        $this->chunkStore()->write($name, $ext, $content);
                    }
                }
            }
        }
        foreach ($data['related'] as $table => $rows) {
            $this->restoreRelated($table, $rows, $done);
        }
        return $result;
    }

    /**
     * Linked rows: only those of the elements just restored, and only when
     * the other side (document, template, event...) still exists.
     */
    private function restoreRelated($table, array $rows, array $done)
    {
        // column => table where its id must exist
        $links = array(
            'site_tmplvar_templates'     => array('tmplvarid' => 'site_tmplvars', 'templateid' => 'site_templates'),
            'site_tmplvar_contentvalues' => array('tmplvarid' => 'site_tmplvars', 'contentid' => 'site_content'),
            'site_tmplvar_access'        => array('tmplvarid' => 'site_tmplvars', 'documentgroup' => 'documentgroup_names'),
            'user_role_vars'             => array('tmplvarid' => 'site_tmplvars', 'roleid' => 'user_roles'),
            'user_values'                => array('tmplvarid' => 'site_tmplvars', 'userid' => 'users'),
            'site_plugin_events'         => array('pluginid' => 'site_plugins', 'evtid' => 'system_eventnames'),
            'site_module_depobj'         => array('module' => 'site_modules'),
            'site_module_access'         => array('module' => 'site_modules', 'usergroup' => 'membergroup_names'),
            'site_module_roles'          => array('module' => 'site_modules'),
        );
        if (!isset($links[$table]) || !count($rows) || !count($this->columns($table))) {
            return;
        }
        $exists = array();
        foreach ($links[$table] as $column => $target) {
            $exists[$column] = array();
            foreach ($this->rows('id', $target) as $row) {
                $exists[$column][(int)$row['id']] = true;
            }
        }
        $key = function ($row) {
            unset($row['id'], $row['value'], $row['rank'], $row['priority']);
            ksort($row);
            return implode('|', $row);
        };
        $ownerTypes = array('tmplvarid' => 'tvs', 'templateid' => 'templates', 'pluginid' => 'plugins', 'module' => 'modules');
        $depTypes = array(10 => 'chunks', 30 => 'plugins', 40 => 'snippets', 50 => 'templates', 60 => 'tvs');
        $keep = array();
        foreach ($rows as $row) {
            $owned = false;
            foreach ($ownerTypes as $column => $type) {
                if (isset($row[$column]) && isset($done[$type][(int)$row[$column]])) {
                    $owned = true;
                }
            }
            if ($table === 'site_module_depobj' && isset($depTypes[(int)$row['type']])
                && isset($done[$depTypes[(int)$row['type']]][(int)$row['resource']])) {
                $owned = true;
            }
            foreach ($exists as $column => $ids) {
                if (!isset($ids[(int)$row[$column]])) {
                    $owned = false;
                }
            }
            if ($owned) {
                unset($row['id']);
                $keep[$key($row)] = $row;
            }
        }
        if (!count($keep)) {
            return;
        }
        // rows left on the site with the same ids
        $first = key($links[$table]);
        $owners = array();
        foreach ($keep as $row) {
            $owners[(int)$row[$first]] = (int)$row[$first];
        }
        foreach ($this->rows('*', $table, self::in($first, $owners)) as $row) {
            unset($keep[$key($row)]);
        }
        $this->insert($table, array_values($keep));
    }
}
