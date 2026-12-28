<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('takeoffs', function (Blueprint $table): void {
            $this->addIndex($table, 'takeoffs', 'updated_at');
            $this->addIndex($table, 'takeoffs', ['status', 'updated_at']);
            $this->addIndex($table, 'takeoffs', ['project_id', 'updated_at']);
        });

        Schema::table('projects', function (Blueprint $table): void {
            $this->addIndex($table, 'projects', 'updated_at');
        });

        Schema::table('bids', function (Blueprint $table): void {
            $this->addIndex($table, 'bids', 'updated_at');
        });

        Schema::table('quotations', function (Blueprint $table): void {
            $this->addIndex($table, 'quotations', ['project_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('takeoffs', function (Blueprint $table): void {
            $this->dropIndex($table, 'takeoffs', 'updated_at');
            $this->dropIndex($table, 'takeoffs', ['status', 'updated_at']);
            $this->dropIndex($table, 'takeoffs', ['project_id', 'updated_at']);
        });

        Schema::table('projects', function (Blueprint $table): void {
            $this->dropIndex($table, 'projects', 'updated_at');
        });

        Schema::table('bids', function (Blueprint $table): void {
            $this->dropIndex($table, 'bids', 'updated_at');
        });

        Schema::table('quotations', function (Blueprint $table): void {
            $this->dropIndex($table, 'quotations', ['project_id', 'id']);
        });
    }

    /**
     * @param  string|list<string>  $columns
     */
    private function addIndex(Blueprint $table, string $name, string|array $columns): void
    {
        $index = $this->indexName($name, $columns);

        if (Schema::hasIndex($name, $index)) {
            return;
        }

        $table->index($columns, $index);
    }

    /**
     * @param  string|list<string>  $columns
     */
    private function dropIndex(Blueprint $table, string $name, string|array $columns): void
    {
        $index = $this->indexName($name, $columns);

        if (! Schema::hasIndex($name, $index)) {
            return;
        }

        $table->dropIndex($index);
    }

    /**
     * @param  string|list<string>  $columns
     */
    private function indexName(string $table, string|array $columns): string
    {
        $columns = implode('_', (array) $columns);

        return $table.'_'.$columns.'_index';
    }
};
