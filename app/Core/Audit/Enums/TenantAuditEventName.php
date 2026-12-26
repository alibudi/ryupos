<?php

namespace App\Core\Audit\Enums;

enum TenantAuditEventName: string
{
    case OnboardingCompleted = 'tenant.onboarding.completed';
    case OwnerCreated = 'tenant.owner.created';

    case ActivationApproved = 'tenant.activation.approved';

    case SubscriptionTrialStarted = 'tenant.subscription.trial_started';
    case SubscriptionPaymentVerified = 'tenant.subscription.payment_verified';

    case InvitationCreated = 'tenant.invitation.created';
    case InvitationResent = 'tenant.invitation.resent';
    case InvitationAccepted = 'tenant.invitation.accepted';
    case InvitationRevoked = 'tenant.invitation.revoked';

    case MembershipCreated = 'tenant.membership.created';

    case RoleAssignmentCreated = 'tenant.role_assignment.created';
    case BranchRoleAssignmentCreated = 'tenant.branch_role_assignment.created';
}

