<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        app(\App\Services\Catalog::class)->prepare();
        // User::factory(10)->create();

        foreach(['Listrik','Air','Transportasi','BBM','Konsumsi','Sewa','Perawatan','Peralatan','Bibit','Pupuk','Obat','Upah pekerja','Lainnya'] as $name) {
            \Illuminate\Support\Facades\DB::table('categories')->updateOrInsert(['type'=>'expense','name'=>$name],['active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        }
    }
}
