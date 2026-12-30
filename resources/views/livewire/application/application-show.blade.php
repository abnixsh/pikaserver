<div>
    <div class="row mb-2 d-flex justify-content-center">
        <div class="col-12 col-xl-8">
            @livewire('application.application-details', ['application' => $application], key('details-'.$application->id))
        </div>
    </div>
    <hr />
    <div class="row mb-2 d-flex justify-content-center">
        <div class="col-12 col-xl-6 col-md-8">
            @livewire('application.license.license-create', ['application' => $application], key('create-'.$application->id))
        </div>
    </div>
    <hr />
    @livewire('application.license.license-index', ['application' => $application], key($application->id))
</div>
