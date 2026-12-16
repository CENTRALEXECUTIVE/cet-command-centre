<?php

namespace Tests\Feature;

use App\Models\Prospect;
use App\Services\Outreach\ProspectImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OutreachBatchKLoadTest extends TestCase
{
    use RefreshDatabase;

    public function test_batch_k_imports_in_house_style_and_none_are_off_target(): void
    {
        app(ProspectImporter::class)->import(base_path('docs/growth/sales/batch-K-south-yorkshire.csv'), null, null);

        $all = Prospect::all();
        $this->assertGreaterThanOrEqual(6, $all->count());
        foreach ($all as $p) {
            $this->assertFalse($p->isNotTarget(), $p->company);
            $this->assertStringStartsWith('Dear ', $p->email_body);
            $this->assertStringContainsString("I'm reaching out from Central Executive Transfers", $p->email_body);
            $this->assertStringEndsWith('Kind regards,', trim($p->email_body));
            $this->assertStringNotContainsString('—', $p->email_body);
        }
        $this->assertSame('info@gripple.com', Prospect::where('company', 'Gripple')->value('contact_email'));
    }
}
