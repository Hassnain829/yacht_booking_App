<?php

namespace App\Enums;

/** How a captain got a trip (bookings.captain_assigned_via, PLAN §7.8): they accepted an offer, or the team chose them. */
enum CaptainAssignedVia: string
{
    case Offer = 'offer';
    case Direct = 'direct';
}
