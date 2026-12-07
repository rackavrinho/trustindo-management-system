export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    is_active: boolean;
    two_factor_enabled?: boolean;
    created_at?: string;
    updated_at?: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    emailVerificationEnabled: boolean;
    canManageUsers: boolean;
    canViewDashboard: boolean;
    canViewAiManager: boolean;
    canViewAudit: boolean;
    canViewSettings: boolean;
    canViewCustomers: boolean;
    canViewTrucking: boolean;
    canViewTrading: boolean;
    canViewQuotations: boolean;
    canViewCustomerPos: boolean;
    canViewDeliveryNotes: boolean;
    canViewFleetUnits: boolean;
    canViewOperationalSchedules: boolean;
    canViewOperationalReconciliations: boolean;
    canViewOperationalMonitoring: boolean;
    canViewServiceCompletions: boolean;
    canViewCustomerInvoices: boolean;
    canViewAccountingCustomerInvoices: boolean;
    canViewPurchaseRequests: boolean;
    canReviewPurchaseRequests: boolean;
    canViewApprovedPurchaseRequests: boolean;
    canViewPaymentRequests: boolean;
    canViewAccountingAccounts: boolean;
    canViewVendorInvoices: boolean;
    canViewPurchasingVendorInvoices: boolean;
    canViewSuppliers: boolean;
    canViewVendorQuotations: boolean;
    canViewVendorPurchaseOrders: boolean;
    canViewGoodsReceipts: boolean;
    canViewReconciliation: boolean;
    canAccessHrga: boolean;
    canAccessQms: boolean;
    canViewInternalAudits: boolean;
    canViewProblemRecords: boolean;
    canViewEmployees: boolean;
    canViewAttendance: boolean;
    canViewLeave: boolean;
    canViewEmployeeTrainings: boolean;
    canViewMedicalRecords: boolean;
    canViewCompanyAssets: boolean;
    roleLabel: string;
    scope: string;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
