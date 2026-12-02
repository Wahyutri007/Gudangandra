<?php
namespace Tests\Feature;
use App\Models\User;
use App\Services\Reports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
class ReportPaginationTest extends TestCase
{
    use RefreshDatabase;
    public function test_thousand_documents_are_paginated_at_database_without_export_truncation(): void
    {
        $user=User::factory()->create();$date=today()->toDateString();$rows=[];
        for($i=0;$i<1000;$i++)$rows[]=['number'=>sprintf('LOAD-%04d',$i),'type'=>'purchase','status'=>'draft','operational_date'=>$date,'user_id'=>$user->id,'idempotency_key'=>(string)Str::uuid(),'request_hash'=>hash('sha256',(string)$i),'payload'=>'[]','created_at'=>now(),'updated_at'=>now()];
        foreach(array_chunk($rows,100) as $batch)DB::table('documents')->insert($batch);
        $reports=app(Reports::class);$f=$reports->filters(['from'=>$date,'to'=>$date]);
        $this->assertSame(1000,$reports->countRows('transactions',$f));
        $page=iterator_to_array($reports->exportRows('transactions',$f+['_page'=>2]));$this->assertCount(31,$page);$this->assertSame('LOAD-0969',$page[1][0]);
        $this->assertCount(1001,iterator_to_array($reports->exportRows('transactions',$f)));
    }
}
