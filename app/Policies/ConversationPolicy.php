<?php

namespace App\Policies;

/**
 * Accès aux lignes `App\Models\Conversation` : propriétaire uniquement (FR-5).
 */
class ConversationPolicy extends PolitiqueProprietaire {}
