<?php

namespace App\Filament\App\Pages;

use App\Models\Conversation;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

/**
 * Conversations gardées de l'utilisateur (FR-86) : les retrouver, les renommer, les
 * supprimer. On y vient depuis la page {@see Assistant}, où elles se poursuivent.
 */
class Conversations extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'assistant/conversations';

    protected static ?string $title = 'Mes conversations';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.app.pages.conversations';

    public function table(Table $table): Table
    {
        return $table
            ->query(Conversation::query())
            ->defaultSort('updated_at', 'desc')
            ->emptyStateHeading('Aucune conversation')
            ->emptyStateDescription('Vos échanges avec l\'assistant apparaîtront ici.')
            ->recordUrl(fn (Conversation $record): string => Assistant::urlDe($record))
            ->columns([
                TextColumn::make('title')->label('Conversation')->searchable()->wrap(),
                TextColumn::make('updated_at')->label('Dernier échange')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->recordActions([
                Action::make('renommer')
                    ->label('Renommer')
                    ->tooltip('Renommer')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->authorize('update')
                    ->fillForm(fn (Conversation $record): array => ['title' => $record->title])
                    ->schema([
                        TextInput::make('title')->label('Titre')->required()->maxLength(Conversation::TITRE_MAX)
                            ->validationMessages(['required' => 'Donnez un titre à la conversation.']),
                    ])
                    ->action(function (Conversation $record, array $data): void {
                        // la date reste celle du dernier échange
                        Conversation::withoutTimestamps(fn (): bool => $record->update(['title' => $data['title']]));
                        Notification::make()->success()->title('Conversation renommée')->send();
                    }),
                DeleteAction::make()
                    ->iconButton()
                    ->tooltip('Supprimer')
                    ->modalHeading('Supprimer cette conversation ?')
                    ->modalDescription('Ses questions et ses réponses seront effacées définitivement.')
                    ->successNotificationTitle('Conversation supprimée'),
            ]);
    }

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('retour')
                ->label('Nouvelle conversation')
                ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                ->url(Assistant::getUrl()),
            Action::make('toutSupprimer')
                ->label('Tout supprimer')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->visible(fn (): bool => Conversation::query()->exists())
                ->requiresConfirmation()
                ->modalHeading('Supprimer toutes vos conversations ?')
                ->modalDescription(fn (): string => sprintf('Conversations effacées définitivement : %d.', Conversation::query()->count()))
                ->modalSubmitActionLabel('Tout supprimer')
                ->action(function (): void {
                    // le global scope restreint la suppression aux conversations de l'utilisateur connecté
                    $nombre = (int) Conversation::query()->delete();
                    Notification::make()->success()->title('Conversations supprimées : '.$nombre)->send();
                }),
        ];
    }
}
