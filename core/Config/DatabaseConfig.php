<?php

declare(strict_types=1);

namespace Shimmie2;

final class DatabaseConfig extends Config
{
    public const CK_CONFIG_TYPED = "config2";

    public function __construct(
        private Database $database
    ) {
        $this->metas = ConfigGroup::get_all_metas();
        $this->values = cache_get_or_set(self::CK_CONFIG_TYPED, function () {
            $values = [];
            foreach ($this->database->get_pairs(
                "SELECT name, value FROM config WHERE value IS NOT NULL"
            ) as $name => $value) {
                $values[$name] = isset($this->metas[$name])
                    ? $this->metas[$name]->type->fromString($value)
                    : $value;
            }
            return $values;
        });
    }

    protected function save(string $name): void
    {
        $this->database->execute("DELETE FROM config WHERE name = :name", ["name" => $name]);
        if (isset($this->values[$name])) {
            $this->database->execute(
                "INSERT INTO config (name, value) VALUES (:name, :value)",
                ["name" => $name, "value" => self::val2str($this->values[$name])]
            );
        }

        // rather than deleting and having some other request(s) do a thundering
        // herd of race-conditioned updates, just save the updated version once here
        Ctx::$cache->set(self::CK_CONFIG_TYPED, $this->values);
        $this->database->notify("config");
    }
}
