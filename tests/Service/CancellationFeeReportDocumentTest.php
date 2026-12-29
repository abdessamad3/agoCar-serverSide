<?php
declare(strict_types=1);
namespace App\Tests\Service;
use App\Service\CancellationFeeReportDocument;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;
final class CancellationFeeReportDocumentTest extends TestCase
{
    public function testOversizedReportStopsBeforeRendering(): void
    {
        $this->expectException(HttpException::class);(new CancellationFeeReportDocument())->render(['data'=>array_fill(0,101,[])]);
    }
    public function testEscapesContextAndPreservesPeriodAndExactSummary(): void
    {
        $report=['context'=>['company'=>'<img src="https://invalid.example/x">','agency'=>'Agence & one','generatedAt'=>'2026-01-01T00:00:00+00:00'],'period'=>['mode'=>'local_days','timezone'=>'Africa/Casablanca','dateFrom'=>'2026-01-01','dateTo'=>null],'meta'=>['total'=>0],'data'=>[],'summary'=>['recognizedFeeIncome'=>'123456789012345.67','retainedAdvanceIncome'=>'0.00','approvedDifferenceIncome'=>'123456789012345.67','waivedDifferences'=>'20.00']];$html=(new CancellationFeeReportDocument())->html($report);$this->assertStringContainsString('&lt;img src=',$html);$this->assertStringNotContainsString('<img src=',$html);$this->assertStringContainsString('123456789012345.67',$html);$this->assertStringContainsString('Africa/Casablanca',$html);$this->assertStringContainsString('2026-01-01 — fin',$html);$this->assertStringContainsString('20.00',$html);$this->assertStringContainsString('ne constitue pas un reçu',$html);
    }
}
