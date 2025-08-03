<?php

namespace Sentinel\Report;

class Report
{
    /** @var list<Issue> */
    private array $issues = [];

    /**
     * @param list<Issue> $issues
     */
    public function addIssues(array $issues): void
    {
        $this->issues = array_merge($this->issues, $issues);
    }

    /**
     * @return list<Issue>
     */
    public function getIssues(): array
    {
        return $this->issues;
    }

    public function getTotalIssues(): int
    {
        return count($this->issues);
    }
}
