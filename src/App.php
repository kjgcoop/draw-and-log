<?php

declare(strict_types=1);

namespace Kjgcoop\DrawAndLog;

/** Builds the handful of objects that the pages and scripts share. */
final class App
{
    public readonly Database $db;
    public readonly Images $images;
    public readonly Prompts $prompts;
    public readonly Days $days;
    public readonly Drawings $drawings;
    public readonly References $references;
    public readonly Auth $auth;
    public readonly Ntfy $ntfy;

    public function __construct(public readonly Config $config)
    {
        $this->db = new Database($config->dataDir . '/draw-and-log.sqlite');
        $this->images = new Images(
            $config->dataDir . '/images',
            $this->db->secret(),
            $config->imageKeepSide,
            $config->imageMaxSide,
            $config->imageMaxMegapixels,
            $config->imageLinkDays,
        );
        $this->prompts = new Prompts($this->db, $this->images);
        $this->days = new Days($this->db, $this->prompts);
        $this->drawings = new Drawings($this->db, $this->images);
        $this->references = new References($this->db, $this->images);
        $this->auth = new Auth($config, $this->db);
        $this->ntfy = new Ntfy($config, $this->images);
    }

    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', $this->config->timezone);
    }

    public function today(): string
    {
        return $this->now()->format('Y-m-d');
    }
}
