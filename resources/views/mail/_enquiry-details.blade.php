<x-mail::table>
| | |
|:--|:--|
| **Reference** | {{ $e->reference }} |
| **Type of enquiry** | {{ $e->type_label }} |
| **Preferred destination** | {{ str_replace('|', '/', $e->destination) }} |
| **Preferred travel date** | {{ $e->travel_date?->format('d M Y') ?? 'Not set' }} |
| **Number of visitors** | {{ $e->visitors }} |
</x-mail::table>
