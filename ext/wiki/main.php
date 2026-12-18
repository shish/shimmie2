<?php

declare(strict_types=1);

namespace Shimmie2;

use GQLA\{Field, Query, Type};
use Jfcherng\Diff\{DiffHelper};

final class WikiUpdateEvent extends Event
{
    public function __construct(
        public User $user,
        public WikiPage $wikipage
    ) {
        parent::__construct();
    }
}

final class WikiDeleteRevisionEvent extends Event
{
    public function __construct(
        public string $title,
        public int $revision
    ) {
        parent::__construct();
    }
}

final class WikiDeletePageEvent extends Event
{
    public function __construct(
        public string $title
    ) {
        parent::__construct();
    }
}

/** @phpstan-type WikiPageRow array{id:string|int,owner_id:string|int,owner_ip:string,date:string,title:string,revision:string|int,locked:string|bool,body:string,reason:?string,body_length:int,insertions:int,deletions:int} */
#[Type(name: "WikiPage")]
final class WikiPage
{
    public int $id;
    public int $owner_id;
    public string $owner_ip;
    #[Field]
    public string $date;
    #[Field]
    public string $title;
    #[Field]
    public int $revision;
    public bool $locked;
    public ?string $reason;
    public bool $exists;
    #[Field]
    public string $body;
    public int $body_length;
    public int $insertions;
    public int $deletions;

    /**
     * @param WikiPageRow $row
     */
    public function __construct(array $row, bool $exists = false)
    {
        $this->id = (int)$row['id'];
        $this->owner_id = (int)$row['owner_id'];
        $this->owner_ip = $row['owner_ip'];
        $this->date = $row['date'];
        $this->title = $row['title'];
        $this->revision = (int)$row['revision'];
        $this->locked = bool_escape($row['locked']);
        $this->reason = $row['reason'];
        $this->exists = $exists;
        $this->body = $row['body'];
        $this->body_length = $row['body_length'];
        $this->insertions = $row['insertions'];
        $this->deletions = $row['deletions'];
    }

    #[Field(name: "owner")]
    public function get_owner(): User
    {
        return User::by_id($this->owner_id);
    }

    public function is_locked(): bool
    {
        return $this->locked;
    }

    public function exists(): bool
    {
        return $this->exists;
    }
}

/**
 * @phpstan-import-type WikiPageRow from WikiPage
 * @extends Extension<WikiTheme>
 */
final class Wiki extends Extension
{
    public const KEY = "wiki";

    #[EventListener]
    public function onLogSiteMetrics(LogSiteMetricsEvent $event): void
    {
        Ctx::$tracer->logGauge(
            "shimmie.site.wiki_page.count",
            (int)Ctx::$database->get_one("SELECT COUNT(DISTINCT title) FROM wiki_pages"),
            unit: "{page}",
        );
        Ctx::$tracer->logGauge(
            "shimmie.site.wiki_revision.count",
            (int)Ctx::$database->get_one("SELECT COUNT(*) FROM wiki_pages"),
            unit: "{revision}",
        );
    }

    #[EventListener]
    public function onDatabaseUpgrade(DatabaseUpgradeEvent $event): void
    {
        $database = Ctx::$database;

        if ($this->get_version() < 1) {
            $database->create_table("wiki_pages", "
				id SCORE_AIPK,
				owner_id INTEGER NOT NULL,
				owner_ip SCORE_INET NOT NULL,
				date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
				title VARCHAR(255) NOT NULL,
				revision INTEGER NOT NULL DEFAULT 1,
                reason VARCHAR(255),
				locked BOOLEAN NOT NULL DEFAULT FALSE,
				body TEXT NOT NULL,
                body_length INTEGER NOT NULL DEFAULT 0,
                insertions INTEGER NOT NULL DEFAULT 0,
                deletions INTEGER NOT NULL DEFAULT 0,
				UNIQUE (title, revision),
				FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE RESTRICT
			");
            $this->set_version(5);
        }
        if ($this->get_version() < 2) {
            $database->execute("
                ALTER TABLE wiki_pages
                ADD COLUMN locked ENUM('Y', 'N') DEFAULT 'N' NOT NULL AFTER REVISION
            ");
            $this->set_version(2);
        }
        if ($this->get_version() < 3) {
            $database->standardise_boolean("wiki_pages", "locked", true);
            $this->set_version(3);
        }
        if ($this->get_version() < 4) {
            $database->execute("ALTER TABLE wiki_pages ADD COLUMN reason VARCHAR(255)");
            $database->execute("UPDATE wiki_pages SET reason='Page creation' WHERE revision = 1");
            $this->set_version(4);
        }
        if ($this->get_version() < 5) {
            $database->execute("ALTER TABLE wiki_pages ADD COLUMN body_length INTEGER NOT NULL DEFAULT 0");
            $database->execute("ALTER TABLE wiki_pages ADD COLUMN insertions INTEGER NOT NULL DEFAULT 0");
            $database->execute("ALTER TABLE wiki_pages ADD COLUMN deletions INTEGER NOT NULL DEFAULT 0");
            $titles = self::get_all_titles();
            foreach ($titles as $title) {
                $history = self::get_history($title);
                $last = \count($history) - 1;
                foreach ($history as $n => $row) {
                    if ($n < $last) {
                        $stats = $this->get_diff_stats($history[$n + 1]["body"], $row["body"]);
                        $stats["body_length"] = \strlen($row["body"]);
                    } else {
                        $stats = [
                            "insertions" => 0,
                            "deletions" => 0,
                            "body_length" => \strlen($row["body"])
                        ];
                    }
                    Ctx::$database->execute(
                        'UPDATE wiki_pages SET body_length=:body_length, insertions=:insertions, deletions=:deletions WHERE id = :id',
                        array_merge($stats, ["id" => $row["id"]])
                    );
                }
            }
            $this->set_version(5);
        }
    }

    #[EventListener]
    public function onPageRequest(PageRequestEvent $event): void
    {
        $page = Ctx::$page;
        $user = Ctx::$user;

        if ($event->page_matches("wiki/{title}/{action}", method: "GET")) {
            $title = $event->get_arg('title');
            $action = $event->get_arg('action');

            if ($action === "history") {
                $this->theme->display_page_history($title);
            } elseif ($action === "edit") {
                $wikipage = self::get_page($title);
                if (self::can_edit($user, $wikipage)) {
                    $this->theme->display_page_editor($wikipage);
                } else {
                    throw new PermissionDenied("You are not allowed to edit this page");
                }
            } elseif ($action === "diff") {
                $r1 = int_escape($event->GET->req('r1'));
                $r2 = int_escape($event->GET->req('r2'));
                $page1 = self::get_page($title, $r1);
                $page2 = self::get_page($title, $r2);
                $this->theme->display_page_diff($title, $page1, $page2);
            }
        }
        if ($event->page_matches("wiki/{title}/{action}", method: "POST")) {
            $title = $event->get_arg('title');
            $action = $event->get_arg('action');

            if ($action === "edit") {
                // we're only here because making a form do a GET request is a
                // pain, so we accept the POST and do a GET redirect
                $page->set_redirect(make_link("wiki/$title/edit"));
            } elseif ($action === "save") {
                $body = $event->POST->req('body');
                $lock = $user->can(WikiPermission::ADMIN) && ($event->POST->get('lock') === "on");
                $wikipage = self::get_page($title);
                if (self::can_edit($user, $wikipage)) {
                    if ($wikipage->exists) {
                        $stats = $this->get_diff_stats($wikipage->body, $body);
                        $wikipage->insertions = $stats["insertions"];
                        $wikipage->deletions = $stats["deletions"];
                    }
                    $wikipage->body = $body;
                    $wikipage->body_length = \strlen($body);
                    $wikipage->locked = $lock;
                    $wikipage->reason = $wikipage->exists ? $event->POST->get('reason') : "Page creation";

                    send_event(new WikiUpdateEvent($user, $wikipage));
                    $u_title = url_escape($title);
                    $page->set_redirect(make_link("wiki/$u_title"));
                } else {
                    throw new PermissionDenied("You are not allowed to edit this page");
                }
            } elseif ($action === "delete_revision") {
                $content = self::get_page($title);
                if ($user->can(WikiPermission::ADMIN)) {
                    $revision = int_escape($event->POST->req('revision'));
                    send_event(new WikiDeleteRevisionEvent($title, $revision));
                    $u_title = url_escape($title);
                    $page->set_redirect(make_link("wiki/$u_title"));
                } else {
                    throw new PermissionDenied("You are not allowed to edit this page");
                }
            } elseif ($action === "delete_all") {
                if ($user->can(WikiPermission::ADMIN)) {
                    send_event(new WikiDeletePageEvent($title));
                    $u_title = url_escape($title);
                    $page->set_redirect(make_link("wiki/$u_title"));
                }
            }
        } elseif ($event->page_matches("wiki/{title}")) {
            $title = $event->get_arg('title');
            if ($title === "wiki:list") {
                $this->theme->display_list_page(self::get_page("wiki:sidebar"));
            } else {
                $revision = int_escape($event->GET->get('revision') ?? "-1");
                $content = self::get_page($title, $revision);
                $this->theme->display_page($content, self::get_page("wiki:sidebar"));
            }
        } elseif ($event->page_matches("wiki")) {
            $page->set_redirect(make_link("wiki/Index"));
        } elseif ($event->page_matches("wiki_latest", paged: true)) {
            $page_num = $event->get_iarg('page_num', 1) - 1;
            $this->theme->display_latest_page($page_num, self::get_page("wiki:sidebar"));
        }
    }

    #[EventListener]
    public function onPageNavBuilding(PageNavBuildingEvent $event): void
    {
        $event->add_nav_link(make_link('wiki'), "Wiki", ["wiki"], "wiki");
    }

    #[EventListener]
    public function onPageSubNavBuilding(PageSubNavBuildingEvent $event): void
    {
        if ($event->parent === "wiki") {
            $event->add_nav_link(make_link('wiki/rules'), "Rules");
            $event->add_nav_link(make_link('ext_doc/wiki'), "Help");
            $event->add_nav_link(make_link('wiki/wiki:list'), "Page list");
            $event->add_nav_link(make_link('wiki_latest'), "Latest changes");
        }
    }

    #[EventListener]
    public function onWikiUpdate(WikiUpdateEvent $event): void
    {
        $wpage = $event->wikipage;
        $reason = $wpage->reason;
        if (!is_null($reason)) {
            $reason = substr(trim($reason), 0, 255);
            if (empty($reason)) {
                $reason = null;
            }
        }

        try {
            if (Ctx::$config->get(WikiConfig::ENABLE_REVISIONS) || !$wpage->exists) {
                $revision = 1 + Ctx::$database->get_one('SELECT MAX(revision) FROM wiki_pages WHERE title = :title', ['title' => $wpage->title]); // 1 + null = 1
                Ctx::$database->execute(
                    "
                        INSERT INTO wiki_pages(owner_id, owner_ip, date, title, revision, locked, body, reason, body_length, insertions, deletions)
                        VALUES (:owner_id, :owner_ip, now(), :title, :revision, :locked, :body, :reason, :body_length, :insertions, :deletions)",
                    ["owner_id" => $event->user->id, "owner_ip" => (string)Network::get_real_ip(),
                    "title" => $wpage->title, "revision" => $revision, "locked" => $wpage->locked, "body" => $wpage->body, "reason" => $reason, "body_length" => $wpage->body_length, "insertions" => $wpage->insertions, "deletions" => $wpage->deletions]
                );
                Log::info("wiki", "Created new revision $revision on wiki $wpage->title");
            } else {
                Ctx::$database->execute(
                    "
                        UPDATE wiki_pages SET owner_id=:owner_id, owner_ip=:owner_ip, date=now(), locked=:locked, body=:body, reason=:reason, body_length=:body_length
                        WHERE title = :title ORDER BY revision DESC LIMIT 1",
                    ["owner_id" => $event->user->id, "owner_ip" => (string)Network::get_real_ip(),
                    "title" => $wpage->title, "locked" => $wpage->locked, "body" => $wpage->body, "reason" => $reason, "body_length" => $wpage->body_length]
                );
                Log::info("wiki", "Created wiki page $wpage->title");
            }
        } catch (\Exception $e) {
            throw new UserError("Somebody else edited that page at the same time :-(");
        }
    }

    #[EventListener]
    public function onWikiDeleteRevision(WikiDeleteRevisionEvent $event): void
    {
        Ctx::$database->execute(
            "DELETE FROM wiki_pages WHERE title=:title AND revision=:rev",
            ["title" => $event->title, "rev" => $event->revision]
        );

        $next = Ctx::$database->get_row(
            'SELECT * FROM wiki_pages
            WHERE title = :title
            AND revision > :revision
            ORDER BY id ASC 
            LIMIT 1',
            ["title" => $event->title, "revision" => $event->revision]
        );
        if (!is_null($next)) { // If it is null, it was the last revision, we do not need to recalculate the diff
            $previous = Ctx::$database->get_row(
                'SELECT * FROM wiki_pages
                WHERE title = :title
                AND revision < :revision
                ORDER BY id DESC 
                LIMIT 1',
                ["title" => $event->title, "revision" => $event->revision]
            );
            if (!is_null($previous)) {
                $stats = self::get_diff_stats($previous["body"], $next["body"]);
            } else { // If previous is null, this now the first, there is 0 diff
                $stats = ["insertions" => 0, "deletions" => 0];
            }
            Ctx::$database->execute(
                'UPDATE wiki_pages SET insertions=:insertions, deletions=:deletions WHERE id = :id',
                array_merge($stats, ["id" => $next["id"]])
            );
        }
        Log::info("wiki", "Deleted revision {$event->revision} on wiki page {$event->title}");
    }

    #[EventListener]
    public function onWikiDeletePage(WikiDeletePageEvent $event): void
    {
        Ctx::$database->execute(
            "DELETE FROM wiki_pages WHERE title=:title",
            ["title" => $event->title]
        );
        Log::info("wiki", "Deleted wiki page {$event->title}");
    }

    /**
     * See if the given user is allowed to edit the given page.
     */
    public static function can_edit(User $user, WikiPage $page): bool
    {
        // admins can edit everything
        if ($user->can(WikiPermission::ADMIN)) {
            return true;
        }

        // only admins can edit system pages (wiki:*)
        if (str_starts_with($page->title, "wiki:")) {
            return false;
        }

        // anon / user can't ever edit locked pages
        if ($page->is_locked()) {
            return false;
        }

        // anon / user can edit if allowed by config
        if ($user->can(WikiPermission::EDIT_WIKI_PAGE)) {
            return true;
        }

        return false;
    }

    /**
     * @return array<array{id: int, owner_id: int, date: string, revision: string, body: string, reason: ?string}>
     */
    public static function get_history(string $title): array
    {
        /** @var array<array{id: int, owner_id: int, date: string, revision: string, body: string, reason: ?string}> */
        return Ctx::$database->get_all(
            "
				SELECT id, owner_id, date, revision, body, reason
				FROM wiki_pages
				WHERE SCORE_ILIKE(title, :title)
				ORDER BY revision DESC
			",
            ["title" => $title]
        );
    }

    /**
     * @return array<array{owner_id: int, date: string, revision: string, reason: ?string, body_length: int, insertions: int, deletions: int}>
     */
    public static function get_diff_history(string $title): array
    {
        /** @var array<array{owner_id: int, date: string, revision: string, reason: ?string, body_length: int, insertions: int, deletions: int}> */
        return Ctx::$database->get_all(
            "
				SELECT owner_id, date, revision, reason, body_length, insertions, deletions
				FROM wiki_pages
				WHERE SCORE_ILIKE(title, :title)
				ORDER BY revision DESC
			",
            ["title" => $title]
        );
    }

    /**
     * @return array{deletions: int, insertions: int}
     */
    public function get_diff_stats(string $old, string $new): array
    {
        DiffHelper::calculate($old, $new, "SideBySide");
        $stats = DiffHelper::getStatistics();
        return ["insertions" => (int)$stats["inserted"], "deletions" => (int)$stats["deleted"]];
    }

    /**
     * @return string[]
     */
    public static function get_all_titles(): array
    {
        return Ctx::$database->get_col("
			SELECT DISTINCT title
			FROM wiki_pages
			ORDER BY title ASC
		");
    }

    #[Query(name: "wiki")]
    public static function get_page(string $title, ?int $revision = null): WikiPage
    {
        // first try and get the actual page
        /** @var WikiPageRow|null */
        $row = Ctx::$database->get_row(
            "
				SELECT *
				FROM wiki_pages
				WHERE SCORE_ILIKE(title, :title)
				AND (:revision = -1 OR revision = :revision)
				ORDER BY revision DESC
			",
            ["title" => $title, "revision" => $revision ?? -1]
        );
        $exists = true;

        // fall back to wiki:default
        // Note that if wiki:default is locked, it will inhibit non-admins from creating a new page, but allows editing if otherwise permitted
        if (empty($row)) {
            $exists = false;
            /** @var WikiPageRow|null */
            $row = Ctx::$database->get_row("
                SELECT *
                FROM wiki_pages
                WHERE title = :title
                ORDER BY revision DESC
			", ["title" => "wiki:default"]);

            // fall further back to manual
            if (empty($row)) {
                $row = [
                    "id" => -1,
                    "owner_ip" => "0.0.0.0",
                    "date" => "1970-01-01 00:00:00",
                    "revision" => 0,
                    "locked" => false,
                    "body" => "This is a default page for when a page is empty, ".
                        "it can be edited by editing [[wiki:default]].",
                    "reason" => "Page creation",
                    "body_length" => 0,
                    "insertions" => 0,
                    "deletions" => 0
                ];
            }

            // correct the default
            $row["title"] = $title;
            $row["owner_id"] = Ctx::$config->get(UserAccountsConfig::ANON_ID) ?? 0;
        }

        return new WikiPage($row, $exists);
    }
}
