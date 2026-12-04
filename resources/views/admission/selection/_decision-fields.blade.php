@include('marketing.partials.fields', ['fields' => [
    'outcome' => ['label' => 'Hasil', 'type' => 'select', 'options' => \App\Models\SelectionDecision::OUTCOMES, 'required' => true],
    'conditions' => ['label' => 'Persyaratan tambahan untuk penerimaan bersyarat', 'type' => 'textarea'],
    'notes' => ['label' => 'Catatan privat', 'type' => 'textarea', 'class' => 'col-12'],
]])
