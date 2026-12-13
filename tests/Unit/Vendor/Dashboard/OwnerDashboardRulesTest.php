<?php

use App\Actions\Admin\Dashboard\GetOwnerDashboardAnalyticsAction;

test('analytics action can be instantiated', function () {
    $action = new GetOwnerDashboardAnalyticsAction;

    expect($action)->toBeInstanceOf(GetOwnerDashboardAnalyticsAction::class);
});
