<?php

namespace App\Enums;

/**
 * The company Discord channels the portal posts to. Each one has its own webhook
 * (config yourflights.discord_webhooks, values from .env). A channel without a webhook only logs.
 */
enum DiscordChannel: string
{
    case FlightReminders = 'flight_reminders';
    case SalesTeam = 'sales_team';
    case DailySalesReport = 'daily_sales_report';
    case NewLeads = 'new_leads';
    case Fines = 'fines';
    case Attendance = 'attendance';
    case FollowUps = 'follow_ups';
    case DueDate = 'due_date';

    /**
     * The channel name as it appears in Discord, e.g. "#flight-reminders".
     */
    public function label(): string
    {
        return '#'.str_replace('_', '-', $this->value);
    }
}
