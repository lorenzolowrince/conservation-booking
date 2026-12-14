<?php

// System Changelog (docs/system-changelog.md).
return [
    // Commit links: "<repo_url>/commit/<hash>", e.g. https://github.com/owner/repo.
    // Leave empty to show the short hash without a link.
    'repo_url' => rtrim((string) env('CHANGELOG_REPO_URL', ''), '/'),

    // Rows per page in the list.
    'per_page' => 100,
];
