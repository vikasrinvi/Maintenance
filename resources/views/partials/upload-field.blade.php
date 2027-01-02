{{-- Same box as partials/step-files, for forms of records. ['label' => 'Contract paper', 'type' => 'contract'] --}}
@include('partials.step-files', ['label' => $label ?? 'Photos and files', 'type' => $type ?? 'document', 'name' => $name ?? 'attachments'])
