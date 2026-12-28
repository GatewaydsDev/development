<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_cipher_keys', function (Blueprint $table): void {
            $table->id();
            $table->string('cipher_key', 64);
            $table->timestamps();
        });

        Schema::create('product_secure_store', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained('products')->cascadeOnDelete();
            $table->binary('payload');
            $table->timestamps();
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE product_secure_store MODIFY payload LONGBLOB NOT NULL');

        DB::table('product_cipher_keys')->insert([
            'cipher_key' => hash('sha256', (string) config('app.key')),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $key = '(SELECT cipher_key FROM product_cipher_keys ORDER BY id LIMIT 1)';

        DB::unprepared('DROP PROCEDURE IF EXISTS product_save');
        DB::unprepared(
            "CREATE PROCEDURE product_save(IN p_product_id BIGINT, IN p_payload LONGTEXT)
            INSERT INTO product_secure_store (product_id, payload, created_at, updated_at)
            VALUES (p_product_id, AES_ENCRYPT(p_payload, {$key}), NOW(), NOW())"
        );

        DB::unprepared('DROP PROCEDURE IF EXISTS product_update');
        DB::unprepared(
            "CREATE PROCEDURE product_update(IN p_product_id BIGINT, IN p_payload LONGTEXT)
            UPDATE product_secure_store
            SET payload = AES_ENCRYPT(p_payload, {$key}), updated_at = NOW()
            WHERE product_id = p_product_id"
        );

        DB::unprepared('DROP PROCEDURE IF EXISTS product_delete');
        DB::unprepared(
            'CREATE PROCEDURE product_delete(IN p_product_id BIGINT)
            DELETE FROM product_secure_store WHERE product_id = p_product_id'
        );

        DB::statement('DROP VIEW IF EXISTS product_secure_overview');
        DB::statement('CREATE VIEW product_secure_overview AS '.$this->select($key));
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('DROP VIEW IF EXISTS product_secure_overview');
            DB::unprepared('DROP PROCEDURE IF EXISTS product_delete');
            DB::unprepared('DROP PROCEDURE IF EXISTS product_update');
            DB::unprepared('DROP PROCEDURE IF EXISTS product_save');
        }

        Schema::dropIfExists('product_secure_store');
        Schema::dropIfExists('product_cipher_keys');
    }

    private function select(string $key): string
    {
        $plain = "CAST(AES_DECRYPT(s.payload, {$key}) AS CHAR)";
        $value = fn (string $path): string => "JSON_UNQUOTE(JSON_EXTRACT({$plain}, '{$path}'))";
        $json = fn (string $path): string => "JSON_EXTRACT({$plain}, '{$path}')";

        return <<<SQL
SELECT
    s.product_id AS id,
    {$plain} AS document,
    {$value('$.name')} AS name,
    {$value('$.abbreviation')} AS abbreviation,
    {$value('$.sku')} AS sku,
    {$value('$.kind')} AS kind,
    {$value('$.description')} AS description,
    {$value('$.notes')} AS notes,
    {$value('$.stc_rating')} AS stc_rating,
    CASE {$value('$.ada')}
        WHEN '1' THEN 1
        WHEN 'true' THEN 1
        WHEN '0' THEN 0
        WHEN 'false' THEN 0
        ELSE NULL
    END AS ada,
    {$value('$.fire_label')} AS fire_label,
    {$value('$.thickness')} AS thickness,
    {$value('$.rf_shielding')} AS rf_shielding,
    {$value('$.manufacturer_name')} AS manufacturer_name,
    {$value('$.category_name')} AS category_name,
    {$value('$.subcategory_name')} AS subcategory_name,
    {$value('$.created_by_name')} AS created_by_name,
    {$value('$.updated_by_name')} AS updated_by_name,
    {$value('$.created_on')} AS created_on,
    {$value('$.updated_on')} AS updated_on,
    DATE_FORMAT(s.created_at, '%m/%d/%Y') AS stored_on,
    DATE_FORMAT(s.updated_at, '%m/%d/%Y') AS changed_on,
    {$json('$.configurations')} AS configurations,
    {$json('$.frames')} AS frames,
    {$json('$.panels')} AS panels,
    {$json('$.finishes')} AS finishes,
    {$json('$.hinges')} AS hinges,
    {$json('$.sound_seals')} AS sound_seals,
    {$json('$.vision_lights')} AS vision_lights,
    {$json('$.thresholds')} AS thresholds,
    {$json('$.handings')} AS handings,
    {$json('$.constructions')} AS constructions,
    {$json('$.parts')} AS parts,
    {$json('$.doors')} AS doors,
    {$json('$.state_prices')} AS state_prices,
    {$json('$.operations')} AS operations
FROM product_secure_store s
SQL;
    }
};
