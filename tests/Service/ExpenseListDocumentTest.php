<?php
declare(strict_types=1);
namespace App\Tests\Service;
use App\Service\ExpenseListDocument;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;
final class ExpenseListDocumentTest extends TestCase
{
    public function testOversizedReportStopsBeforeRendering(): void
    {
        $this->expectException(HttpException::class);(new ExpenseListDocument())->render(['data'=>array_fill(0,101,[])]);
    }
    public function testFullDescriptionsFlowOutsideTableAndMetadataIsEscaped(): void
    {
        $description=str_repeat('Description complète <img src="https://invalid.example/x"> & origine. ',30);$r=['context'=>['company'=>'<script>company</script>','agency'=>'Agence','generatedAt'=>'2026-01-01T00:00:00Z'],'filters'=>['timezone'=>'Africa/Casablanca','dateFrom'=>null,'dateTo'=>'2026-01-02','supplierId'=>null,'vehicleId'=>null,'paymentStatus'=>'all','category'=>null,'search'=>'<b>filter</b>'],'meta'=>['total'=>1],'totals'=>['expenseAmount'=>'123456789012345.67','paidAmount'=>'0.00','outstandingAmount'=>'123456789012345.67','operatingCost'=>'123456789012345.67'],'data'=>[['expenseId'=>1,'source'=>'registered_expense','incurredAt'=>'2026-01-01T00:00:00Z','supplierId'=>2,'vehicleId'=>null,'paymentStatus'=>'unpaid','amount'=>'1.00','paidAmount'=>'0.00','outstandingAmount'=>'1.00','operatingCost'=>'1.00','recoverableVatAmount'=>'0.00','supplierName'=>'Supplier & original','category'=>'reparation','dueDate'=>null,'archived'=>true,'description'=>$description]]];$html=(new ExpenseListDocument())->html($r);$this->assertStringNotContainsString('<script>',$html);$this->assertStringNotContainsString('<img src=',$html);$this->assertStringContainsString('&lt;b&gt;filter&lt;/b&gt;',$html);$this->assertStringContainsString('123456789012345.67',$html);$this->assertStringContainsString('Africa/Casablanca',$html);$dom=new \DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new \DOMXPath($dom);$this->assertSame(0,$xp->query('//table//p[@class="detail"]')->length);$this->assertStringContainsString($description,$xp->query('//p[@class="detail"]')->item(0)->textContent);
    }
}
