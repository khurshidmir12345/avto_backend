<?php

namespace App\Filament\Widgets;

use App\Enums\ElonStatus;
use App\Filament\Pages\Inbox;
use App\Filament\Resources\Reports\ReportResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\MoshinaElon;
use App\Models\Report;
use App\Models\SupportChat;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;

/**
 * Dashboard'ning eng yuqori qismi: e'tibor talab qiladigan asosiy ko'rsatkichlar.
 */
class AdminOverviewStats extends StatsOverviewWidget
{
    protected static ?int $sort = -10;

    protected ?string $pollingInterval = '30s';

    protected function getStats(): array
    {
        $today = Carbon::today();

        $unread = Inbox::unreadTotal();
        $openChats = SupportChat::query()->where('status', SupportChat::STATUS_OPEN)->where('unread_count', '>', 0)->count();

        $usersTotal = User::query()->where('is_admin', false)->count();
        $usersToday = User::query()->where('is_admin', false)->where('created_at', '>=', $today)->count();

        $elonsActive = MoshinaElon::query()->where('holati', ElonStatus::Active->value)->count();
        $elonsToday = MoshinaElon::query()->where('created_at', '>=', $today)->count();

        $pendingReports = Report::query()->where('status', Report::STATUS_PENDING)->count();

        return [
            Stat::make('Javob kutayotgan xabarlar', number_format($unread))
                ->description($unread > 0 ? "{$openChats} ta Telegram suhbat + ilova chati" : 'Hammasiga javob berilgan')
                ->descriptionIcon($unread > 0 ? 'heroicon-m-chat-bubble-left-ellipsis' : 'heroicon-m-check-circle')
                ->color($unread > 0 ? 'danger' : 'success')
                ->url(Inbox::getUrl(['filter' => 'unread'])),

            Stat::make('Foydalanuvchilar', number_format($usersTotal))
                ->description("Bugun +{$usersToday}")
                ->descriptionIcon('heroicon-m-user-plus')
                ->color($usersToday > 0 ? 'success' : 'gray')
                ->url(UserResource::getUrl('index')),

            Stat::make('Faol e\'lonlar', number_format($elonsActive))
                ->description("Bugun +{$elonsToday} ta yangi")
                ->descriptionIcon('heroicon-m-truck')
                ->color('primary'),

            Stat::make('Kutilayotgan shikoyatlar', number_format($pendingReports))
                ->description($pendingReports > 0 ? 'Ko\'rib chiqish kerak' : 'Yangi shikoyat yo\'q')
                ->descriptionIcon($pendingReports > 0 ? 'heroicon-m-flag' : 'heroicon-m-check-circle')
                ->color($pendingReports > 0 ? 'warning' : 'success')
                ->url(ReportResource::getUrl('index')),
        ];
    }
}
