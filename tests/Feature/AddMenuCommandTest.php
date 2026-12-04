<?php

declare(strict_types=1);

use VmEngine\Authman\Console\AddMenuCommand;

it('adds the entry to a config without a nav section, once', function (): void {
    $entry = "['component' => 'webms::admin-sidebar']";
    $patched = AddMenuCommand::patch("<?php\n\nreturn [\n    'a' => 1,\n];\n", $entry);

    expect($patched)->toContain("'authman.admin.users.index'")->toContain($entry)->toContain("'a' => 1");
});

it('adds the entry to an existing nav items list', function (): void {
    $patched = AddMenuCommand::patch("<?php\nreturn [\n    'nav' => [\n        'items' => [\n        ],\n    ],\n];\n", "['x' => 1]");

    expect($patched)->toContain("'items' => [\n            ['x' => 1],");
});

it('returns null instead of claiming success when the nav block has an unexpected shape', function (): void {
    $source = "<?php\n// 'nav' is mentioned here only\nreturn [\n    'nav' => ['links' => []],\n];\n";

    expect(AddMenuCommand::patch($source, "['x' => 1]"))->toBeNull();
});
