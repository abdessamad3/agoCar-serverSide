<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Security\Workspace\PermissionCatalog;
use PHPUnit\Framework\TestCase;

final class PermissionCatalogTest extends TestCase
{
    public function testExplicitDenialOverridesOwnerRoleAndGrant(): void
    {
        $this->assertFalse((new PermissionCatalog())->allowed('rental.price_override', ['owner'], ['rental.price_override'], ['rental.price_override']));
    }

    public function testUnknownActionCannotBeGrantedEvenToOwner(): void
    {
        $this->assertFalse((new PermissionCatalog())->allowed('unregistered.action', ['owner'], ['unregistered.action'], []));
    }

    public function testEmployeeDoesNotInheritManagerAuthority(): void
    {
        $catalog = new PermissionCatalog();
        $this->assertFalse($catalog->allowed('rental.price_override', ['employee'], [], []));
        $this->assertTrue($catalog->allowed('rental.price_override', ['manager'], [], []));
    }

    public function testMultipleRolesCombineWithinSameAgency(): void
    {
        $catalog = new PermissionCatalog();
        $this->assertTrue($catalog->allowed('payment.record', ['employee', 'accountant'], [], []));
        $this->assertTrue($catalog->allowed('report.financial_view', ['employee', 'accountant'], [], []));
        $this->assertFalse($catalog->allowed('payment.refund', ['employee', 'accountant'], [], []));
    }

    public function testKnownExplicitGrantDoesNotAuthorizeOtherOperations(): void
    {
        $catalog = new PermissionCatalog();
        $this->assertTrue($catalog->allowed('payment.refund', ['employee'], ['payment.refund'], []));
        $this->assertFalse($catalog->allowed('rental.price_override', ['employee'], ['payment.refund'], []));
    }
    public function testVehicleProfileGrantsRemainSeparateFromPhotosAndExplicitDenials(): void
    {
        $catalog=new PermissionCatalog();
        foreach(['owner','manager'] as $role){$this->assertTrue($catalog->allowed('vehicle.create',[$role],[],[]));$this->assertTrue($catalog->allowed('vehicle.update',[$role],[],[]));$this->assertFalse($catalog->allowed('vehicle.image_upload',[$role],[],[]));}
        foreach(['employee','mechanic','accountant'] as $role)$this->assertFalse($catalog->allowed('vehicle.update',[$role],[],[]));
        $this->assertTrue($catalog->allowed('vehicle.update',['employee'],['vehicle.update'],[]));$this->assertFalse($catalog->allowed('vehicle.update',['owner'],['vehicle.update'],['vehicle.update']));
    }
}
