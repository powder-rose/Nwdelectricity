<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }

/** Explicit service allowlist, in the historical lead enrichment order. */
function nwdFeedbackServiceRegistry() {
    return array(
        'phase-neutral'=>array('file'=>'phase-neutral.php','copy'=>'nwdPhaseNeutralCopy','validate'=>'nwdPhaseNeutralValidate','lead'=>'nwdPhaseNeutralLead'),
        'rcd'=>array('file'=>'rcd.php','copy'=>'nwdRcdCopy','validate'=>'nwdRcdValidate','lead'=>'nwdRcdLead'),
        'power-tools'=>array('file'=>'power-tools.php','copy'=>'nwdPowerToolsCopy','validate'=>'nwdPowerToolsValidate','lead'=>'nwdPowerToolsLead'),
        'laboratory'=>array('file'=>'laboratory.php','copy'=>'nwdLaboratoryCopy','validate'=>'nwdLaboratoryValidate','lead'=>'nwdLaboratoryLead'),
        'insulation'=>array('file'=>'insulation.php','copy'=>'nwdInsulationCopy','validate'=>'nwdInsulationValidate','lead'=>'nwdInsulationLead'),
        'grounding'=>array('file'=>'grounding.php','copy'=>'nwdGroundingCopy','validate'=>'nwdGroundingValidate','lead'=>'nwdGroundingLead'),
        'breakers'=>array('file'=>'breakers.php','copy'=>'nwdBreakersCopy','validate'=>'nwdBreakersValidate','lead'=>'nwdBreakersLead'),
        'cables'=>array('file'=>'cables.php','copy'=>'nwdCablesCopy','validate'=>'nwdCablesValidate','lead'=>'nwdCablesLead'),
        'commissioning'=>array('file'=>'commissioning.php','copy'=>'nwdCommissioningCopy','validate'=>'nwdCommissioningValidate','lead'=>'nwdCommissioningLead'),
        'tehotchet'=>array('file'=>'tehotchet.php','copy'=>'nwdTehotchetCopy','validate'=>'nwdTehotchetValidate','lead'=>'nwdTehotchetLead'),
        'continuity'=>array('file'=>'continuity.php','copy'=>'nwdContinuityCopy','validate'=>'nwdContinuityValidate','lead'=>'nwdContinuityLead'),
        'lightning'=>array('file'=>'lightning.php','copy'=>'nwdLightningCopy','validate'=>'nwdLightningValidate','lead'=>'nwdLightningLead'),
        'cablefault'=>array('file'=>'cablefault.php','copy'=>'nwdCablefaultCopy','validate'=>'nwdCablefaultValidate','lead'=>'nwdCablefaultLead'),
        'avr'=>array('file'=>'avr.php','copy'=>'nwdAvrCopy','validate'=>'nwdAvrValidate','lead'=>'nwdAvrLead'),
        'relay'=>array('file'=>'relay.php','copy'=>'nwdRelayCopy','validate'=>'nwdRelayValidate','lead'=>'nwdRelayLead'),
        'phasing'=>array('file'=>'phasing.php','copy'=>'nwdPhasingCopy','validate'=>'nwdPhasingValidate','lead'=>'nwdPhasingLead'),
        'thermal'=>array('file'=>'thermal.php','copy'=>'nwdThermalCopy','validate'=>'nwdThermalValidate','lead'=>'nwdThermalLead'),
        'single-line'=>array('file'=>'single-line.php','copy'=>'nwdSingleLineCopy','validate'=>'nwdSingleLineValidate','lead'=>'nwdSingleLineLead'),
        'registration-etl'=>array('file'=>'registration-etl.php','copy'=>'nwdRegistrationEtlCopy','validate'=>'nwdRegistrationEtlValidate','lead'=>'nwdRegistrationEtlLead'),
        'illumination'=>array('file'=>'illumination.php','copy'=>'nwdIlluminationCopy','validate'=>'nwdIlluminationValidate','lead'=>'nwdIlluminationLead'),
        'industrial'=>array('file'=>'industrial.php','copy'=>'nwdIndustrialCopy','validate'=>'nwdIndustrialValidate','lead'=>'nwdIndustrialLead'),
        'cable-repair'=>array('file'=>'cable-repair.php','copy'=>'nwdCableRepairCopy','validate'=>'nwdCableRepairValidate','lead'=>'nwdCableRepairLead'),
        'grounding-passport'=>array('file'=>'grounding-passport.php','copy'=>'nwdGroundingPassportCopy','validate'=>'nwdGroundingPassportValidate','lead'=>'nwdGroundingPassportLead'),
        'soil-resistivity'=>array('file'=>'soil-resistivity.php','copy'=>'nwdSoilResistivityCopy','validate'=>'nwdSoilResistivityValidate','lead'=>'nwdSoilResistivityLead'),
        'protection-operation'=>array('file'=>'protection-operation.php','copy'=>'nwdProtectionOperationCopy','validate'=>'nwdProtectionOperationValidate','lead'=>'nwdProtectionOperationLead'),
        'phasing-ru'=>array('file'=>'phasing-ru.php','copy'=>'nwdPhasingRuCopy','validate'=>'nwdPhasingRuValidate','lead'=>'nwdPhasingRuLead'),
        'occupational-safety'=>array('file'=>'occupational-safety.php','copy'=>'nwdOccupationalSafetyCopy','validate'=>'nwdOccupationalSafetyValidate','lead'=>'nwdOccupationalSafetyLead'),
        'fire-safety'=>array('file'=>'fire-safety.php','copy'=>'nwdFireSafetyCopy','validate'=>'nwdFireSafetyValidate','lead'=>'nwdFireSafetyLead'),
        'grounding-loop'=>array('file'=>'grounding-loop.php','copy'=>'nwdGroundingLoopCopy','validate'=>'nwdGroundingLoopValidate','lead'=>'nwdGroundingLoopLead'),
        'touch-step-voltage'=>array('file'=>'touch-step-voltage.php','copy'=>'nwdTouchStepVoltageCopy','validate'=>'nwdTouchStepVoltageValidate','lead'=>'nwdTouchStepVoltageLead'),
        'paper-insulated-cable'=>array('file'=>'paper-insulated-cable.php','copy'=>'nwdPaperInsulatedCableCopy','validate'=>'nwdPaperInsulatedCableValidate','lead'=>'nwdPaperInsulatedCableLead'),
        'xlpe-cable'=>array('file'=>'xlpe-cable.php','copy'=>'nwdXlpeCableCopy','validate'=>'nwdXlpeCableValidate','lead'=>'nwdXlpeCableLead'),
        'mobile-hv-lab'=>array('file'=>'mobile-hv-lab.php','copy'=>'nwdMobileHvLabCopy','validate'=>'nwdMobileHvLabValidate','lead'=>'nwdMobileHvLabLead'),
        'hv-testing'=>array('file'=>'hv-testing.php','copy'=>'nwdHvTestingCopy','validate'=>'nwdHvTestingValidate','lead'=>'nwdHvTestingLead'),
        'power-transformer'=>array('file'=>'power-transformer.php','copy'=>'nwdPowerTransformerCopy','validate'=>'nwdPowerTransformerValidate','lead'=>'nwdPowerTransformerLead'),
        'instrument-transformer'=>array('file'=>'instrument-transformer.php','copy'=>'nwdInstrumentTransformerCopy','validate'=>'nwdInstrumentTransformerValidate','lead'=>'nwdInstrumentTransformerLead'),
        'hv-fuse'=>array('file'=>'hv-fuse.php','copy'=>'nwdHvFuseCopy','validate'=>'nwdHvFuseValidate','lead'=>'nwdHvFuseLead'),
        'oil-breaker'=>array('file'=>'oil-breaker.php','copy'=>'nwdOilBreakerCopy','validate'=>'nwdOilBreakerValidate','lead'=>'nwdOilBreakerLead'),
        'capacitor-testing'=>array('file'=>'capacitor-testing.php','copy'=>'nwdCapacitorTestingCopy','validate'=>'nwdCapacitorTestingValidate','lead'=>'nwdCapacitorTestingLead'),
        'tubular-arrester'=>array('file'=>'tubular-arrester.php','copy'=>'nwdTubularArresterCopy','validate'=>'nwdTubularArresterValidate','lead'=>'nwdTubularArresterLead'),
        'power-quality'=>array('file'=>'power-quality.php','copy'=>'nwdPowerQualityCopy','validate'=>'nwdPowerQualityValidate','lead'=>'nwdPowerQualityLead'),
        'sks-testing'=>array('file'=>'sks-testing.php','copy'=>'nwdSksTestingCopy','validate'=>'nwdSksTestingValidate','lead'=>'nwdSksTestingLead')
    );
}

function nwdFeedbackResolveService($mode) {
    $registry=nwdFeedbackServiceRegistry();
    return is_string($mode) && isset($registry[$mode]) ? $registry[$mode] : null;
}

function nwdFeedbackLoadService(array $service) {
    require_once __DIR__.'/'.$service['file'];
}

function nwdFeedbackServiceCopy(array $service) {
    nwdFeedbackLoadService($service);
    $copy=$service['copy'];
    return $copy();
}

function nwdFeedbackEnrichServices(array $lead) {
    $services=nwdFeedbackServiceRegistry();
    // Preserve the original loading and application order. The adapters
    // themselves decide whether a lead matches their canonical URL.
    foreach ($services as $service) {
        nwdFeedbackLoadService($service);
    }
    foreach ($services as $service) {
        $enrich=$service['lead'];
        $lead=$enrich($lead);
    }
    return $lead;
}
