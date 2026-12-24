<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Artist\PlansController as ArtistPlansController;
use App\Models\UserDetail;

/**
 * Studio account → Plans: the admin's Studio plans, with the same billing as artists (Stripe
 * subscription on the plan's product, card form, trials, renewal-time downgrades, invoices).
 * The choice is kept on the studio user's user_details (plan_id, plan_billing_period, billing_*):
 * 0 = Founding, NULL = no plan yet.
 */
class PlansController extends ArtistPlansController
{
    protected const AUDIENCE = 'Studio';

    protected const ROUTE_PREFIX = 'studio.account.plans';

    protected const VIEW = 'studio.account.plans';

    /** Studios have no booking fee term (the plan card shows included artists instead). */
    protected function bookingFeeTerm(?UserDetail $userDetail): ?array
    {
        return null;
    }
}
