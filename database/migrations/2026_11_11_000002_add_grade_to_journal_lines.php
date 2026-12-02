<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::table('journal_lines',function(Blueprint $t){$t->foreignId('product_grade_id')->nullable()->constrained()->restrictOnDelete();$t->index(['product_grade_id','account_code']);}); }
    public function down(): void { Schema::table('journal_lines',function(Blueprint $t){$t->dropForeign(['product_grade_id']);$t->dropIndex(['product_grade_id','account_code']);$t->dropColumn('product_grade_id');}); }
};
