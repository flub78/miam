{{-- Variable : $numeros (list<int>), numéros affichés à l'utilisateur, dans l'ordre des images. --}}
Numéros des images jointes, dans l'ordre : {{ implode(', ', array_map(fn (int $numero): string => "photo {$numero}", $numeros)) }}. Désigne toujours une photo par ce numéro.
