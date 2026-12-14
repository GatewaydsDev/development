<?php

namespace App\Console\Commands;

class RelocatePublicFiles extends MigrateFilesToPrivate
{
    protected $signature = 'app:relocate-public-files
                            {--dry-run : Report changes without writing, updating, or deleting files}';

    protected $description = 'Move sensitive files off the public disk into private storage and keep the stored relative path';
}
