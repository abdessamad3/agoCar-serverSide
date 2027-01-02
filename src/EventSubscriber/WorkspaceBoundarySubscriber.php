<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Utilisateur;
use App\Security\Workspace\WorkspaceMode;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/** After workspace activation, every account reaches only converted controller actions. */
final class WorkspaceBoundarySubscriber implements EventSubscriberInterface
{
    private const CONVERTED = [
        \App\Controller\Api\WorkspaceVehicleController::class => ['create', 'update'],
        \App\Controller\Api\PasswordController::class => ['change'],
        \App\Controller\Api\CompanyStorageUsageController::class => ['registryBackfill'],
        \App\Controller\Api\PlatformBackupSettingsController::class => ['settings'],
        \App\Controller\Api\PlatformStorageController::class => ['check', 'read'],
        \App\Controller\Api\UploadLimitsController::class => ['platformUpdate', 'companyUpdate'],
        \App\Controller\Api\VehicleImageController::class => ['upload'],
        \App\Controller\Api\VehicleBankDocumentController::class => ['upload'],
        \App\Controller\Api\CashSettlementController::class => ['record', 'reject', 'approve', 'correctionPreview', 'correctPayments'],
        \App\Controller\Api\CashReviewController::class => ['record'],
        \App\Controller\Api\ExpenseAttachmentController::class => ['upload'],
        \App\Controller\Api\SharedBankController::class => ['create', 'provision', 'archive', 'reactivate', 'correctOpening'],
        \App\Controller\Api\WorkspaceExpenseController::class => ['createSupplier', 'create', 'pay', 'updateSupplier', 'archiveSupplier', 'reactivateSupplier'],
        \App\Controller\Api\FinancialAccountStateController::class => ['archive', 'reactivate'],
        \App\Controller\Api\FinancialOpeningCorrectionController::class => ['record'],
        \App\Controller\Api\ExpenseVatController::class => ['record', 'platformUpdate'],
        \App\Controller\Api\VehicleFinancingScheduleController::class => ['preview', 'record', 'previewUpdate', 'updateSchedule', 'earlyPaymentPreview', 'earlyPayment', 'previewClosure', 'closeBankFinancing', 'installmentPreview', 'installmentPayment'],
        \App\Controller\Api\RentalPaymentCorrectionController::class => ['record', 'excessPreview', 'recordExcess', 'voidExcess', 'voidExcessPreview'],
        \App\Controller\Api\RentalPaymentVoidController::class => ['record'],
        \App\Controller\Api\CustomerCreditRefundController::class => ['record','printReceipt'],
        \App\Controller\Api\CustomerCreditUseController::class => ['record'],
        \App\Controller\Api\CancellationFeePaymentController::class => ['record'],
        \App\Controller\Api\RentalRefundController::class => ['record', 'printReceipt'],
        \App\Controller\Api\RentalPaymentController::class => ['record'],
        \App\Controller\Api\FinancialAccountController::class => ['open'],
        \App\Controller\Api\AccountTransferController::class => ['record'],
        \App\Controller\Api\RentalCancellationController::class => ['cancel', 'preview', 'decideFee', 'paidPreview', 'feeAllocationPreview', 'recordFeeAllocationReview', 'executeFeeAllocation', 'cancelPaid'],
        \App\Controller\Api\RentalAgreementRevisionController::class => ['revise'],
        \App\Controller\Api\RentalConfirmationController::class => ['confirm'],
        \App\Controller\Api\RentalFollowUpController::class => ['record'],
        \App\Controller\Api\ReservationPricingReviewController::class => ['preview', 'accept'],
        \App\Controller\Api\RentalPolicyController::class => ['update', 'platformUpdate'],
        \App\Controller\Api\TarifSaisonnierController::class => ['create', 'update', 'delete'],
        \App\Controller\Api\ReservationController::class => ['create', 'update'],
        \App\Controller\Api\ClientController::class => ['create', 'update', 'uploadDocument', 'deleteDocument'],
        \App\Controller\Api\WorkspaceController::class => ['index', 'agencies', 'access'],
        \App\Controller\Api\PlatformMembershipController::class => ['upsert'],
        \App\Controller\Api\AuthController::class => ['login', 'register', 'refresh', 'logout', 'getCurrentUser'],
        \App\Controller\Api\ErrorLogController::class => ['reportClientError'],
    ];
    private const READ_DIRECTORIES = [
        \App\Controller\Api\CompanyStorageUsageController::class => ['own', 'platform', 'registryAudit', 'registryPreview'],
        \App\Controller\Api\PlatformStorageController::class => ['usage', 'alerts'],
        \App\Controller\Api\UploadLimitsController::class => ['platformRead', 'companyRead', 'settings'],
        \App\Controller\Api\VehicleImageController::class => ['listing', 'download'],
        \App\Controller\Api\VehicleBankDocumentController::class => ['listing', 'download', 'sources', 'targets'],
        \App\Controller\Api\VehicleFinancingScheduleController::class => ['listing', 'show', 'history', 'version', 'payments', 'payment', 'installments', 'paymentSources', 'paymentOptions'],
        \App\Controller\Api\RentalCancellationController::class => ['feeAllocationReviews', 'feeAllocationReview', 'feeAllocationExecution'],
        \App\Controller\Api\SharedBankController::class => ['listing', 'show', 'entries', 'access', 'stateHistory', 'openingHistory'],
        \App\Controller\Api\CashSettlementController::class => ['listing', 'detail', 'corrections', 'exportCorrections', 'exportCorrectionSpreadsheet'],
        \App\Controller\Api\CashReviewController::class => ['preview', 'listing', 'detail'],
        \App\Controller\Api\ExpenseAttachmentController::class => ['listing', 'download'],
        \App\Controller\Api\WorkspaceExpenseController::class => ['suppliers', 'supplierBalance', 'listing', 'read', 'payments', 'supplierProfileHistory', 'supplierStateHistory', 'exportExcel', 'exportPdf', 'exportSuppliers'],
        \App\Controller\Api\FinancialAccountStateController::class => ['history'],
        \App\Controller\Api\FinancialOpeningCorrectionController::class => ['history'],
        \App\Controller\Api\ExpenseVatController::class => ['read', 'settings', 'platformRead'],
        \App\Controller\Api\RentalPaymentCorrectionController::class => ['listing', 'exportHistory'],
        \App\Controller\Api\RentalPaymentVoidController::class => ['listing'],
        \App\Controller\Api\CustomerCreditRefundController::class => ['listing','receiptHistory'],
        \App\Controller\Api\CustomerCreditUseController::class => ['listing'],
        \App\Controller\Api\CancellationFeePaymentController::class => ['listing'],
        \App\Controller\Api\CustomerCreditController::class => ['listing'],
        \App\Controller\Api\CancellationFeeReportController::class => ['listing', 'export', 'exportExcel'],
        \App\Controller\Api\RentalRefundController::class => ['preview', 'show', 'receiptHistory'],
        \App\Controller\Api\RentalPaymentController::class => ['listing'],
        \App\Controller\Api\FinancialAccountController::class => ['listing', 'show', 'entries', 'receivingOptions', 'refundOptions', 'exportEntries', 'exportDirectory'],
        \App\Controller\Api\AccountTransferController::class => ['listing', 'options', 'export'],
        \App\Controller\Api\RentalAgreementRevisionController::class => ['prices', 'price', 'revisions'],
        \App\Controller\Api\RentalAlternativeController::class => ['listing'],
        \App\Controller\Api\RentalFollowUpController::class => ['listing'],
        \App\Controller\Api\RentalPolicyController::class => ['show', 'platformShow'],
        \App\Controller\Api\TarifSaisonnierController::class => ['list', 'show', 'preview'],
        \App\Controller\Api\VoitureController::class => ['list', 'show'],
        \App\Controller\Api\ReservationController::class => ['list', 'show'],
        \App\Controller\Api\ClientController::class => ['list', 'show', 'debtors', 'listDocuments', 'downloadDocument'],
        \App\Controller\Api\CompanyController::class => ['list', 'show'],
        \App\Controller\Api\BureauController::class => ['list', 'show'],
    ];

    public function __construct(private TokenStorageInterface $tokens, private WorkspaceMode $mode) {}

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::CONTROLLER => ['enforceBoundary', 100]];
    }

    public function enforceBoundary(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        if (!str_starts_with($request->getPathInfo(), '/api')) return;
        $user = $this->tokens->getToken()?->getUser();
        if (!$this->mode->isEnabled() && (!$user instanceof Utilisateur || (!$user->isScopedAccessEnabled() && !$user->isMustChangePassword()))) return;
        if ($user instanceof Utilisateur && !$user->isActif()) throw new AccessDeniedHttpException('Account is not active.');
        $controller = $event->getController();
        if ($user instanceof Utilisateur && $user->isMustChangePassword()) {
            $personal = is_array($controller) && is_object($controller[0]) && (
                ($controller[0] instanceof \App\Controller\Api\PasswordController && $controller[1] === 'change') ||
                ($controller[0] instanceof \App\Controller\Api\AuthController && in_array($controller[1], ['login','refresh','logout','getCurrentUser'], true)) ||
                ($controller[0] instanceof \App\Controller\Api\ErrorLogController && $controller[1] === 'reportClientError')
            );
            if (!$personal) throw new AccessDeniedHttpException('Change your password before continuing.');
        }
        if (is_array($controller) && is_object($controller[0])) {
            foreach (self::CONVERTED as $class => $methods) {
                if ($controller[0] instanceof $class && in_array($controller[1], $methods, true)) return;
            }
            if ($user instanceof Utilisateur && $request->isMethod('GET')) {
                foreach (self::READ_DIRECTORIES as $class => $methods) {
                    if ($controller[0] instanceof $class && in_array($controller[1], $methods, true)) return;
                }
            }
        }
        throw new AccessDeniedHttpException('This operation is not available in the selected workspace.');
    }
}
