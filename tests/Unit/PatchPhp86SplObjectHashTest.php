<?php

require_once __DIR__.'/../../scripts/patch-php86-spl-object-hash.php';

test('the php 8.6 object hash patch rewrites laravel calls and stays idempotent', function () {
    $original = <<<'PHP'
<?php

function patch_probe($concrete, $argument, $scope): void
{
    $buildStack[] = spl_object_hash($concrete);
    $hash = is_object($argument) ? spl_object_hash($argument) : $argument;
    $scopes[spl_object_hash($scope)] = $scope;
}
PHP;

    $patched = patchPhp86SplObjectHash($original);

    expect($patched)->toContain('(string) spl_object_id($concrete)')
        ->and($patched)->toContain('(string) spl_object_id($argument)')
        ->and($patched)->toContain('(string) spl_object_id($scope)')
        ->and($patched)->not->toContain('spl_object_hash(')
        ->and(patchPhp86SplObjectHash($patched))->toBe($patched);

    $file = tempnam(sys_get_temp_dir(), 'php86-hash');
    file_put_contents($file, $patched);

    expect(shell_exec('php -l '.escapeshellarg($file)))->toContain('No syntax errors');

    unlink($file);
});
