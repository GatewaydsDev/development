<?php

require_once __DIR__.'/../../scripts/patch-php86-session-handlers.php';

test('the php 8.6 session patch adds the required methods and stays idempotent', function () {
    $original = <<<'PHP'
<?php

class DatabaseSessionHandler
{
    public function close(): bool
    {
        return true;
    }

    public function read($sessionId): string|false
    {
        return '';
    }
}
PHP;

    $patched = patchPhp86SessionHandler($original, 'return ! is_null($this->getQuery()->find($id));');

    expect($patched)->toContain('function create_sid(): string')
        ->and($patched)->toContain('function validateId($id): bool')
        ->and($patched)->toContain('return ! is_null($this->getQuery()->find($id));')
        ->and(patchPhp86SessionHandler($patched, 'return true;'))->toBe($patched);

    $file = tempnam(sys_get_temp_dir(), 'php86-session');
    file_put_contents($file, $patched);

    expect(shell_exec('php -l '.escapeshellarg($file)))->toContain('No syntax errors');

    unlink($file);
});
