<?php
/**
 * ElementCleaner - finds which elements the site still uses
 *
 * Reads the calls ({{chunk}}, [[snippet]], [*tv*], names between quotes) in
 * the code of the site, then follows them starting from what is certainly
 * alive: documents, their templates, active plugins and modules, settings and
 * files. A chunk called only by a template without documents is not in use.
 *
 * @author  Nicola Lambathakis http://www.tattoocms.it/
 * @license GPL
 */
class ElementCleanerUsage
{
    const MAX_FILES = 5000;
    const MAX_FILE_SIZE = 1048576;

    private $cleaner;
    private $base;
    /** lowercase name => ids (old sites have duplicated names), by type */
    private $index = array();
    /** source key => target key => true */
    private $edges = array();
    /** source key => label parts array(type, name) */
    private $sources = array();
    /** sources alive by themselves */
    private $roots = array();
    private $live = array();
    /** target key => source keys */
    private $refs = array();

    public function __construct(ElementCleaner $cleaner, $base)
    {
        $this->cleaner = $cleaner;
        $this->base = $base;
    }

    public function run()
    {
        $elements = $this->cleaner->elements(array_keys(ElementCleaner::$types));
        foreach (array('chunks', 'snippets', 'tvs') as $type) {
            $this->index[$type] = array();
            foreach ($elements[$type] as $id => $el) {
                $this->index[$type][self::lower($el['name'])][] = $id;
            }
        }
        foreach ($elements as $type => $list) {
            foreach ($list as $id => $el) {
                $root = ($type === 'templates' && $el['blocked'] !== '' && $el['blocked'] !== 'blocked_locked')
                    || ($type === 'templates' && $el['docs'])
                    || (($type === 'plugins' || $type === 'modules') && !$el['disabled']);
                $this->source($type . ':' . $id, $type, $el['name'], $root);
            }
        }

        $store = $this->cleaner->chunkStore();
        $this->each('site_templates', 'id,content', '', function ($row) {
            $this->scan('templates:' . $row['id'], $row['content'], false);
        });
        $this->each('site_htmlsnippets', 'id,name,snippet', '', function ($row) use ($store) {
            $this->scan('chunks:' . $row['id'], $store ? $store->resolve((string)$row['name'], (string)$row['snippet']) : $row['snippet'], false);
        });
        $this->each('site_snippets', 'id,snippet,properties', '', function ($row) {
            $this->scan('snippets:' . $row['id'], $row['snippet'] . "\n'" . $row['properties'] . "'", true);
        });
        $this->each('site_plugins', 'id,plugincode,properties', '', function ($row) {
            $this->scan('plugins:' . $row['id'], $row['plugincode'] . "\n'" . $row['properties'] . "'", true);
        });
        $this->each('site_modules', 'id,modulecode,properties', '', function ($row) {
            $this->scan('modules:' . $row['id'], $row['modulecode'] . "\n'" . $row['properties'] . "'", true);
        });
        $this->each('site_tmplvars', 'id,elements,display_params,default_text', '', function ($row) {
            $this->scan('tvs:' . $row['id'], $row['elements'] . "\n'" . $row['display_params'] . "'\n" . $row['default_text'], true);
        });
        // TVs belong to the templates they are assigned to
        foreach ($this->cleaner->rows('tmplvarid,templateid', 'site_tmplvar_templates') as $row) {
            $this->edge('templates:' . (int)$row['templateid'], 'tvs:' . (int)$row['tmplvarid']);
        }
        if (count($this->cleaner->columns('user_role_vars'))) {
            $this->source('roles:0', 'roles', '', true);
            foreach ($this->cleaner->rows('tmplvarid', 'user_role_vars') as $row) {
                $this->edge('roles:0', 'tvs:' . (int)$row['tmplvarid']);
            }
        }

        $calls = function ($column) {
            $or = array();
            foreach (array('{{', '[[', '[!', '[*', '@CHUNK') as $tag) {
                $or[] = $column . " LIKE '%" . $tag . "%'";
            }
            return '(' . implode(' OR ', $or) . ')';
        };
        $this->each('site_content', 'id,pagetitle,content,introtext,longtitle,description',
            'deleted=0 AND (' . $calls('content') . ' OR ' . $calls('introtext') . ' OR ' . $calls('longtitle') . ' OR ' . $calls('description') . ')',
            function ($row) {
                $key = 'documents:' . $row['id'];
                $this->source($key, 'documents', $row['pagetitle'], true);
                $this->scan($key, $row['content'] . "\n" . $row['introtext'] . "\n" . $row['longtitle'] . "\n" . $row['description'], false);
            });
        $this->each('site_tmplvar_contentvalues', 'id,contentid,value', $calls('value'), function ($row) {
            $key = 'documents:' . (int)$row['contentid'];
            if (!isset($this->sources[$key])) {
                $this->source($key, 'documents', '#' . (int)$row['contentid'], true);
            }
            $this->scan($key, $row['value'], false);
        });
        foreach ($this->cleaner->rows('setting_name,setting_value', 'system_settings') as $row) {
            $key = 'settings:' . $row['setting_name'];
            $this->source($key, 'settings', $row['setting_name'], true);
            $this->scan($key, "'" . $row['setting_value'] . "'", true);
        }
        $this->files();
        $this->walk();
        return $this;
    }

    /**
     * "used", "unused", or "" for plugins and modules, which nothing calls.
     */
    public function state($type, $id)
    {
        if ($type === 'plugins' || $type === 'modules') {
            return '';
        }
        return isset($this->live[$type . ':' . $id]) ? 'used' : 'unused';
    }

    /**
     * Live sources that call an element, without those in the selection.
     *
     * @return array key => array(type, name)
     */
    public function usedBy($type, $id, array $sel = array())
    {
        $list = array();
        foreach (isset($this->refs[$type . ':' . $id]) ? array_keys($this->refs[$type . ':' . $id]) : array() as $key) {
            list($t, $i) = explode(':', $key, 2);
            if (isset($this->live[$key]) && !isset($sel[$t][$i])) {
                $list[$key] = $this->sources[$key];
            }
        }
        return $list;
    }

    /**
     * Elements of the selection to keep, because something that stays calls
     * them. What is kept keeps in turn what it calls.
     */
    public function toKeep(array $sel)
    {
        $keep = array();
        do {
            $again = false;
            foreach ($sel as $type => $ids) {
                foreach ($ids as $id) {
                    if (count($this->usedBy($type, $id, $sel))) {
                        $keep[$type][$id] = $id;
                        unset($sel[$type][$id]);
                        $again = true;
                    }
                }
            }
        } while ($again);
        return $keep;
    }

    // ------------------------------------------------------------- reading

    private static function lower($s)
    {
        return function_exists('mb_strtolower') ? mb_strtolower(trim($s), 'UTF-8') : strtolower(trim($s));
    }

    private function source($key, $type, $name, $root)
    {
        $this->sources[$key] = array($type, (string)$name);
        if ($root) {
            $this->roots[$key] = true;
        }
    }

    private function edge($from, $to)
    {
        if ($from !== $to && isset($this->sources[$from])) {
            $this->edges[$from][$to] = true;
            $this->refs[$to][$from] = true;
        }
    }

    /** Rows in small groups: the code of a big site does not fit in memory. */
    private function each($table, $fields, $where, $callback)
    {
        $last = 0;
        do {
            $rows = $this->cleaner->rows($fields, $table, ($where !== '' ? $where . ' AND ' : '') . 'id>' . $last, 'id', '200');
            foreach ($rows as $row) {
                $last = (int)$row['id'];
                $callback($row);
            }
        } while (count($rows) === 200);
    }

    private function found($from, array $types, $name)
    {
        $name = self::lower($name);
        foreach ($types as $type) {
            foreach ($name !== '' && isset($this->index[$type][$name]) ? $this->index[$type][$name] : array() as $id) {
                $this->edge($from, $type . ':' . $id);
            }
        }
    }

    /**
     * @param bool $code PHP or configuration: names between any quotes count
     */
    private function scan($from, $text, $code)
    {
        $text = (string)$text;
        if ($text === '') {
            return;
        }
        $patterns = array(
            array('/\{\{\s*([^{}\[\]`?&|:!]+)/', array('chunks')),
            array('/@CHUNK[:\s]+([^`\'"\[\]{}\r\n|]+)/i', array('chunks')),
            array('/\[[\[!]\s*([^\[\]!?&`:\r\n]+)/', array('snippets')),
            array('/\[\*#?([^*:\[\]\r\n]+)/', array('tvs')),
            array('/\[\+(?:tv\.)?([^+:\[\]\r\n]+)/', array('tvs')),
        );
        foreach ($patterns as $p) {
            if (preg_match_all($p[0], $text, $m)) {
                foreach (array_unique($m[1]) as $name) {
                    $this->found($from, $p[1], $name);
                }
            }
        }
        // parameters: `name`, 'name', "a,b", key=Label;string;name. Blade and PHP in a template use quotes too
        $quotes = $code || strpos($text, '<?') !== false || strpos($text, '@') !== false || strpos($text, '$') !== false;
        $seen = array();
        foreach (preg_split($quotes ? '/[`\'"]/' : '/`/', $text) as $i => $part) {
            // without quotes only the odd parts are inside the backticks
            if (!$quotes && $i % 2 === 0) {
                continue;
            }
            foreach (preg_split('/[,;|=:&\r\n]+/', $part) as $name) {
                $name = trim($name);
                if ($name !== '' && strlen($name) <= 200 && !isset($seen[$name])) {
                    $seen[$name] = true;
                    $this->found($from, array('chunks', 'snippets', 'tvs'), $name);
                }
            }
        }
    }

    /**
     * Files that may hold the site's own templates.
     */
    private function files()
    {
        $n = 0;
        foreach (array('views', 'assets/templates', 'assets/chunks', 'core/custom') as $dir) {
            if (!is_dir($this->base . $dir)) {
                continue;
            }
            $filter = new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($this->base . $dir, FilesystemIterator::SKIP_DOTS),
                function ($file) {
                    $path = str_replace('\\', '/', $file->getPathname());
                    // views/chunks/ holds the code of the chunks, already read
                    return !$file->isLink() && !in_array($file->getFilename(), array('vendor', 'node_modules', '.git'), true)
                        && substr($path, -13) !== '/views/chunks';
                }
            );
            foreach (new RecursiveIteratorIterator($filter, RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD) as $file) {
                if (!preg_match('/\.(php|html?|tpl|twig|latte|json)$/i', $file->getFilename()) || !$file->isReadable()
                    || $file->getSize() > self::MAX_FILE_SIZE) {
                    continue;
                }
                if (++$n > self::MAX_FILES) {
                    return;
                }
                $path = substr(str_replace('\\', '/', $file->getPathname()), strlen($this->base));
                $this->source('files:' . $path, 'files', $path, true);
                $this->scan('files:' . $path, file_get_contents($file->getPathname()), true);
            }
        }
    }

    private function walk()
    {
        $this->live = $this->roots;
        $todo = array_keys($this->roots);
        while (count($todo)) {
            $key = array_pop($todo);
            foreach (isset($this->edges[$key]) ? $this->edges[$key] : array() as $target => $x) {
                if (!isset($this->live[$target])) {
                    $this->live[$target] = true;
                    $todo[] = $target;
                }
            }
        }
    }
}
