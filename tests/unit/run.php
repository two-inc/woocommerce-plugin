<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
// Registered for the whole suite and inert until armed, so every other spec runs with a subscriber present.
require __DIR__ . '/fixtures/orderpostprocessing.php';
require __DIR__ . '/fixtures/builderorders.php';
require __DIR__ . '/OrderPostprocessingSpec.php';
require __DIR__ . '/TaxCodeSpec.php';
require __DIR__ . '/TaxCodeAdminSpec.php';
require __DIR__ . '/EnvironmentOptionsSpec.php';
require __DIR__ . '/AllowedFieldsSpec.php';
require __DIR__ . '/OrderTermWireSpec.php';
require __DIR__ . '/PendingRecoverySpec.php';
require __DIR__ . '/BuyerPhoneSpec.php';
require __DIR__ . '/StoreApiCompanySpec.php';
require __DIR__ . '/WcAjaxSessionSpec.php';

final class TinyAssert
{
    public static function same($expected, $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException($message !== '' ? $message : 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    }

    public static function true($value, string $message = ''): void
    {
        if ($value !== true) {
            throw new RuntimeException($message !== '' ? $message : 'Expected true, got ' . var_export($value, true));
        }
    }
}

final class BrandConfigSpec
{
    public static function runAll(): void
    {
        $tests = [
            'testBrandLoaderReturnsTwoDefaults',
            'testCheckoutTitleRendersConfiguredValueVerbatim',
            'testTheEnglishInstallTitleIsClearedOnce',
            'testAShopThatNeverChoseTermsOffersItsDefaultTerm',
            'testGatewayIdAndMetaIdentityUnchanged',
            'testConstantsMatchBrandConfig',
            'testBrandFileFilterMergesOverDefaults',
            'testEnvVarCannotEscapeBrandsDirectory',
            'testCheckoutFieldsHookFires',
            'testInvoiceEmailFieldHasNoPlaceholder',
            'testFieldPrioritiesMatchDesiredCheckoutOrder',
            'testBillingCompanyDisplayAlwaysRegisteredRegardlessOfCheckbox',
            'testNativeBillingCompanyRegisteredWhenCoreDropsIt',
            'testNativeBillingCompanyNeverOverwritten',
            'testCompanyPriorityClampPreventsInversionAboveOptionals',
            'testLocaleDefaultCountryPriorityStaysBelowCompany',
            'testBuyerCompanyNameComesFromTheCapture',
            'testConfirmationUrlHookReceivesUrlAndOrderId',
            'testOrderPayloadHookAugmentsBody',
            'testPaymentTermsLineHookAdjustsLineItems',
            'testFeeLineItemNameUsesResolvedLabelWithoutPrefix',
            'testEditOrderAppliesSameBrandHooks',
            'testShippingDetailsOmitTrackingWithoutMeta',
            'testShippingDetailsFromShipmentTrackingMeta',
            'testProcessUpdateRefusesTerminalStates',
            'testRefusedEditMarksTheOrderOnce',
            'testHtmlEncodedAddressTextIsTheSameOrder',
            'testTheChangeHashIgnoresTheMerchantUrls',
            'testCompletionSendsAPendingInvoiceEditFirst',
            'testAdminOrderSaveReachesTheEditPath',
            'testDeclaresFeatureCompatibility',
            'testBlocksStylesheetFollowsTheStylesheetItDependsOn',
            'testShippingDetailsCarriedByCreateAndEditBodies',
            'testShippingDetailsFilterOverrides',
            'testShippingDetailsFilterGarbageDiscarded',
            'testShippingRateFollowsTheControlTable',
            'testShippingTaxRateComesFromShopRatesAndReconciles',
            'testRefundTaxRatesComeFromTheParentOrder',
            'testTaxHelpersKeepTheirPre300CallForms',
            'testDefaultShippingTaxClassSettingIsRemoved',
            'testLegacyOrderCreateFilterRunsBeforeOrderPayload',
            'testBrandFileReturningNonArrayFallsBackToDefaults',
            'testMetaKeysDeriveFromBrandPrefix',
            'testConfirmationUrlParamsDeriveFromBrandPrefix',
            'testAvailabilityGateAbsentForTwoBrand',
            'testAvailabilityGateRemovesGatewayWhenUnmet',
            'testAvailabilityGateKeepsGatewayAtExactMinimum',
            'testAvailabilityGateComparesNetNotGross',
            'testAvailabilityGateLeavesTheCartAloneBeforeWpLoaded',
            'testAvailabilityGateRestrictsBillingCountry',
            'testSupportedBuyerCountriesNormalisesApiField',
            'testAvailabilityGateJudgesMerchantBuyerCountryAllowlist',
            'testMerchantBuyerCountryAllowlistIntersectsBrandGate',
            'testBuyerCountrySupportJudgesEachAllowlistState',
            'testProcessPaymentGuardsReturnAFailureArray',
            'testOrderCreationResolvesTheCompanyAcrossBothAddressRoles',
            'testBlocksTileChoiceDrivesTheSurchargeGate',
            'testBlocksCompanyRowRevealedOnlyWhereTheSearchNeedsIt',
            'testBlocksCompanyAttributeRevealedOnlyWhereTheSearchNeedsIt',
            'testADisabledGatewayLeavesTheStoresCompanyFieldAsSet',
            'testOrderCreationRefusesAnUnsupportedBuyerCountry',
            'testOrderIntentRefusesAnUnsupportedBuyerCountry',
            'testOrderCreationRefusesADeclinedOrderIntent',
            'testOrderIntentRecordsItsVerdictForOrderCreation',
            'testOrderIntentVerdictFollowsTheBuyer',
            'testAnExpiredOrderIntentVerdictIsNoAnswer',
            'testExpiredOrderIntentVerdictsAreDeletedWithGuestSessions',
            'testAvailabilityGateSkipsMinimumsOnEmptyCart',
            'testGatewayIsWithheldOnThePayForOrderPage',
            'testMerchantMinimumRaisesTheBar',
            'testMerchantMinimumValidationRejectsValuesAtOrBelowPlatformMinimum',
            'testMerchantMinimumValidationSkipsFloorCheckAcrossCurrencies',
            'testPaymentValidationErrorFilterVetoes',
            'testConfirmationPageDetectionFollowsBrandPrefix',
            'testConfirmationCsrfTokenAcceptsOldAndNewParamName',
            'testPaymentTermsResolveBackendIntersectAdminSubset',
            'testMerchantAvailableTermsFetchNormalisesCachesAndServesStale',
            'testUnresolvedTermSetNamesItsRealCause',
            'testStaleMerchantFiguresAreNeverPresentedAsCurrent',
            'testTheNoKeyStateStillNamesTheRealStalenessCause',
            'testHealthSummaryIsGreenOnlyWhileTheFiguresAreCurrent',
            'testMerchantAvailableTermsInvalidatedOnMerchantIdChange',
            'testDeactivationNeverClearsSettings',
            'testUninstallCleanupClearsSettingsAndTermCache',
            'testMerchantRecordFetchSharedAcrossConsumersAndOffTheBlob',
            'testMerchantRecordRefetchedOnIdentityChangingSave',
            'testMerchantRecordResolvesAMissingOrStaleMerchantId',
            'testNightlyMerchantRecordRefreshScheduledAtLocalMidnight',
            'testOnDemandMerchantRecordRefreshReplacesCacheOrKeepsLastKnownGood',
            'testForcedRefreshEntryPointsSpendOneFetchNotTwo',
            'testSurchargeCapSaveValidatesAgainstLiveRecord',
            'testRefreshMerchantRecordAjaxGateRefusesUngatedRequests',
            'testLegacyDaysOnInvoiceOptionRowsDropped',
            'testPaymentTermsValidationNonDestructiveOnUnresolvedOrNarrowedList',
            'testSurchargeGridPreservesRowsNotOnTheForm',
            'testChipFeeAmountCarriesCurrencySymbolNotCode',
            'testTermsConsentRendersInTheGatewayDescription',
            'testTermsConsentIsDrivenByTheBrandDescriptor',
            'testTermsConsentReachesTheTileAfterTheDescriptionIsSanitized',
            'testOverlayCanSuppressTheBaseTermsConsent',
            'testTermsGateIsSilentForABrandWithNoTermsPage',
            'testTermsConsentCopyIsTranslatedInEveryLocale',
            'testPaymentTermsDefaultPreferenceOrder',
            'testMerchantDefaultTermStoredValueDistinguishesUnset',
            'testDefaultTermOptionsLeadWithAutomatic',
            'testFabricatedDueInDaysRowIsDroppedOnce',
            'testBuyerFeeShareShapes',
            'testBuyerFeeShareRounding',
            'testRoundingStepOptionsCanonicalAndNarrowed',
            'testRoundingStepValidationEnforcesBrandOptions',
            'testSurchargeGridValidationNormalisesAndRejects',
            'testSurchargeGridEnforcesMerchantFixedCap',
            'testSurchargeRefusalIsVisibleAndNothingPartiallySaves',
            'testAnInvalidSurchargeFigureNamesItselfInTheSurvivingNoticeBucket',
            'testAnEmptyTermSelectionIsRefusedAndTheDefaultTermStands',
            'testStoredCustomTermNormalisation',
            'testDeprecatedCustomTermRendersKeepOrRemove',
            'testDeprecatedCustomTermSaveStates',
            'testDeprecatedCustomTermFoldsInOnlyAgainstAResolvedOfferedSet',
            'testDeprecatedCustomTermWriteGuardHoldsEverySettingsWrite',
            'testDeprecatedCustomTermCopyIsTranslatedInEveryLocale',
            'testNoTranslationPutsASpaceBeforePunctuation',
            'testChipCopyIsTranslatedInEveryLocale',
            'testZeroCapOnAnUnrenderedRowDoesNotBlockEnabling',
            'testDisablingSurchargesIsNeverBlockedByAZeroCap',
            'testUnrecognisedSurchargeMethodIsRefusedOnSave',
            'testUnrecognisedSurchargeMethodIsRefusedAtRuntime',
            'testUnrecognisedSurchargeMethodWithdrawsTwoOnly',
            'testSurchargeCapZeroAmountFromApiMeansNoLimit',
            'testSurchargeGridCurrencyNoteNamesTheStoreCurrency',
            'testSurchargeGridHelpTextOmitsMaxOnCurrencyMismatch',
            'testSurchargeGridNotesShareTheGridsWidthContainer',
            'testSurchargeFeeStandardModeUnchanged',
            'testSurchargeFeeCustomClassTaxedAtSelectedClassRates',
            'testSurchargeFeeAlwaysZeroNeverTaxed',
            'testSurchargeChipAmountMatchesFeeLineTaxBasis',
            'testSurchargeFeeLabelDefaultWordingPerTermsBasis',
            'testSurchargeFeeLabelOverridesIgnoreTermsBasis',
            'testSurchargeFeeCustomClassFallsBackWhenClassDeleted',
            'testSurchargeTaxSettingsValidationAndStaleNotice',
            'testNeverTaxedTreatmentSuppressedUnconditionally',
            'testSurchargeTaxTreatmentRequiresExplicitSelection',
            'testPaymentTermsValidationRequiresSelection',
            'testDefaultTermCoercedToOfferedSet',
            'testOrderPayloadCarriesSelectedTermOnly',
            'testCartFeeAndOrderPayloadChargeTheSameTerm',
            'testPaymentTermsInvalidPostFallsBackToDefault',
            'testPaymentTermsDisabledMeansNoPayloadTerms',
            'testPaymentTermsTypeOfferedOnlyToShopsAlreadyOnEndOfMonth',
            'testChipCopyStatesTheTermType',
            'testSoleTraderAvailableWhenRegistryListsIt',
            'testSoleTraderTokensMintedRegardlessOfCountry',
            'testSoleTraderTokensMintedWithNoCountryPosted',
            'testSoleTraderTokensMintedForCapableCountry',
            'testSoleTraderTokensEchoNormalisedCountry',
            'testSoleTraderHasNoMerchantToggleSetting',
            'testSkipConfirmAuthRendersUnderDebugOptions',
            'testSkipConfirmAuthStoredValueSurvivesSectionMove',
            'testSkipConfirmAuthCopyIsTranslatedInEveryLocale',
            'testDisableSslVerifyRendersUnderDiagnostics',
            'testVendorNameFieldHasCaptionAndHelpText',
            'testFormFieldDescriptionsUseOverlayProductNameNotTwo',
            'testSoleTraderHiddenWhenRegistryOmitsIt',
            'testSoleTraderRegistryErrorFallsBackToNoSoleTrader',
            'testSoleTraderRegistryRejectsMalformedCountry',
            'testSoleTraderRegistryResponseCachedPerRequest',
            'testSoleTraderTypesCachedOutsideTheSession',
            'testSoleTraderTokenMintReadsHeaderCaseInsensitively',
            'testSoleTraderTokenMintFailsClosed',
            'testSoleTraderSignupUrlFollowsEnvAndFilter',
            'testEnvironmentModeNormalisesStoredCheckoutEnv',
            'testEnvironmentHostFollowsModeAndBrandTemplate',
            'testLocaleFollowsRequestLocaleWithEnglishFallback',
            'testCheckoutHostFollowsStoredModeNotHostname',
            'testServiceHostsShareTheApiHostsEnvironment',
            'testDevHostOverridesAreIndependentAndProductionSafe',
            'testOrderEditNeverCarriesTheOrganisationNumber',
            'testCompanyIdFieldHasNoFormatValidationToTripOverAPrefixedNumber',
            'testCheckoutEnvOptionsPreserveStoredModeWithoutSettingsApi',
            'testInvoiceDownloadStreamsPdf',
            'testInvoiceDownloadFulfillingIsInfoNotice',
            'testInvoiceDownloadFulfilledRetriesOnceThenStreams',
            'testInvoiceDownloadFulfilledRetryFailureIsError',
            'testInvoiceDownloadOtherStateNamesState',
            'testInvoiceDownloadOtherErrorKeepsTodayBehaviour',
            'testInvoiceDownloadMissingOrderIdIsError',
            'testInvoiceDownload200NonPdfIsError',
            'testInvoiceDownloadCreditNoteOmitsVOriginal',
            'testInvoiceDownloadCapabilityGate',
            'testInvoiceDownloadTokenScopedToOrderAndVariant',
            'testTheInvoiceLinkWaitsForTwosFulfilment',
            'testInvoiceDownloadNoticeIsolatedPerOrder',
            'testInvoiceStreamFilenameSanitizesOrderId',
            'testNegativeDiscountGuardPassesLegitimateDiscount',
            'testNegativeDiscountGuardThrowsOnNegativeLineDiscount',
            'testOrderDiscountIsFlooredAtZeroAndNeverRefused',
            'testNegativeDiscountGuardNoFalsePositiveFromEarlyRounding',
            'testNegativeDiscountGuardSkipsRefundLineItems',
            'testFxSameCurrencyShortCircuitsWithoutNetwork',
            'testFxCrossRatesFromEurPivotTable',
            'testFxFreshCacheServesAcrossRequestsWithoutRefetch',
            'testFxStaleRefreshFailureFallsBackToLastKnownGood',
            'testFxMalformedResponsesAreRejected',
            'testFxUncachedCurrencyRefetchesOnceThenConcludes',
            'testFxFreshTableMissingCurrencyDoesNotRefetch',
            'testFxCorruptedStoredTableIsRejectedNotFatal',
            'testFxDuplicateScheduleGuardedByUniqueFlag',
            'testFxFirstScheduledRunIsNearTermNotOneIntervalOut',
            'testFxColdCacheFetchesOnceAndFailureThrottlesRetries',
            'testFxGateFailsClosedWhenNoRateEverFetched',
            'testFxGateConvertsBasketAcrossCurrencies',
            'testFxGateUsesLastKnownGoodOnApiFailure',
            'testFxMerchantMinimumJudgedAcrossCurrencies',
            'testBuyerFeeShareConvertsFixedAndCapAcrossCurrencies',
            'testBuyerFeeShareFailsClosedWhenNoRateAvailable',
            'testGateWithholdsMethodWhenSurchargeCurrencyUnquotable',
            'testGateKeepsMethodWhenSurchargeIsPercentageOnly',
            'testGateKeepsMethodWhenTheOnlyMonetaryComponentIsAZeroCap',
            'testBuyerFeeShareTreatsANegativeStoredCapAsAbsent',
            'testGateFxCheckAppliesWhereTheBasketIsNotJudged',
            'testBuyerFeeShareSameCurrencyNeverTouchesFx',
            'testBuyerFeeShareRelaysAConfiguredZeroCapVerbatim',
            'testBuyerFeeShareRoundsMonetaryValuesToTwoDecimalPlaces',
            'testFeeRequestGrossAmountIsRoundedToTwoDecimalPlaces',
            'testTermFeeServedFromCacheAcrossRequestsOnUnchangedCartState',
            'testTermFeeCacheMissesOnCartTotalChange',
            'testTermFeeCacheMissesOnCurrencyChange',
            'testTermFeeCacheMissesOnBuyerCountryChange',
            'testTermFeeCacheMissesOnDifferentTerm',
            'testTermFeeTransportFailureNotCachedAcrossRequests',
            'testUnquotableSurchargeIsReportedNotSilentlyDropped',
            'testAResolvedZeroSurchargeIsNotReportedAsAFailure',
            'testWrongCurrencyQuoteSaysWhyTheSurchargeIsMissing',
            'testSurchargePricingCeilingIsSharedByEveryPath',
            'testGateWithholdsMethodWhenTheChargedTermCouldNotBePriced',
            'testMerchantRatesRefuseAnUnrenderableAnswer',
            'testTermFeeChipsCarryNoStandInZero',
            'testBuyerFeeShareCapRoundingToZeroRelaysZeroCap',
            'testBuyerFeeShareFixedRoundingToZeroChargesZero',
            'testSurchargeFxDiagnosticLogsGatedByDebugLogging',
            'testBuyerFeeShareAbsentCapChargesUncappedPercentage',
            'testStoredCommaDecimalCapIsNormalisedNotDropped',
            'testCartFeeSkippedOnQuoteCurrencyMismatch',
            'testMinimumDescriptionShowsConvertedFloorWhenRateAvailable',
            'testDeployedCommitGitlinkWinsOverSidecar',
            'testGarbageOrEmptySidecarFallsThroughToGitlink',
            'testGarbageOrEmptyGitlinkFallsThroughToSidecar',
            'testNoProvenanceSourcesYieldsBareVersion',
            'testClientVersionNeverEmitsTrailingPlus',
            'testClientVersionSuffixesShortShaWhenStamped',
            'testClientVersionIsQueryEncodedAsPlus',
            'testPaymentBoxOrdersTaglineChipsThenSoleTrader',
            'testAboutControlRendersBetweenTheLabelAndThePaymentBox',
            'testPaymentMethodTemplateOverrideIsScopedToThisGateway',
            'testAboutIconIsAnAnchorWrappedIcon',
            'testAboutControlIsWithheldWholeOrNotAtAll',
            'testAboutTooltipEscapesTheBrandProductName',
            'testAboutControlFallsBackIntoTheHiddenPaymentBoxWhenATemplateOverrideWins',
            'testPaymentMethodTemplateIsStillCoreVerbatim',
            'testTemplatePinIgnoresOnlyPhpComments',
            'testTermChipGroupIsNamedByANonLabelHeading',
            'testPaymentBoxRendersCompanySearchTileSlotBetweenSoleTraderAndIntentMessage',
            'testDeclinedBoxCarriesCompanyTemplate',
            'testSelectedTermInputPrecedesChipsContainer',
            'testBrandWithoutTaglineEmitsNoTaglineBlock',
            'testTaglineSentenceIsPlatformCopyWithBrandFaqLink',
            'testRetiredFreeFormSubtitleKeyIsInert',
            'testNonStringBrandFaqUrlEmitsNoTagline',
            'testIntentApprovedNoticeDisabledBrandEmitsNoBlock',
            'testIntentApprovedNoticeDefaultBrandCarriesBothVariants',
            'testIntentApprovedNoticeBrandTemplateUsedVerbatim',
            'testIntentApprovedNoticeEmptyCopyOverrideIsInert',
            'testIntentApprovedNoticeSwitchAbsentDefaultsOn',
            'testIntentApprovedNoticeOverlayDeclaringNothingKeepsNoticeOn',
            'testIntentApprovedNoticeInvalidSwitchReportsAndDefaultsOn',
            'testIntentDeclinedNoticeSuppressed',
            'testIntentLoaderRendersTheSharedSpinnerAndVisibleText',
            'testIntentVerdictBoxesHoldABareSentence',
            'testIntentVerdictBoxesAreAnnounced',
            'testIntentLoaderCopyIsTranslatedInEveryLocale',
            'testBusyRetryCopyIsTranslatedInEveryLocale',
            'testCompanyRequiredCopyIsTranslatedInEveryLocale',
            'testPoTranslationParserRejectsWhatItMustReject',
            'testIntentLoaderSuppressedWithTheNoticeButErrorBoxesSurvive',
            'testCompanySearchTileSlotAndDeclinedTemplateSurviveNoticeSuppression',
            'testAssetVersionTracksFileMtimeNotPluginVersion',
            'testAssetVersionFallsBackToPluginVersionWhenFileMissing',
            'testCompanySearchLocationDerivedFromEnableCompanySearchBothDirections',
            'testCompanySearchLocationFallsBackToPaymentTileOnNullOrEmpty',
            'testCompanySearchLocationSettingDroppedFromUpgradedInstalls',
            'testEnableCompanySearchForOthersSettingDroppedFromUpgradedInstalls',
            'testAddressLookupIsOffWhereverCompanySearchIsOff',
            'testCategorizeVerificationResultDistinguishesFailureReasons',
            'testVerifyApiKeyDistinguishesUnreachableFromNotConfigured',
            'testOnlyARejectedApiKeyRevertsOnSave',
            'testTheKeyAndEnvironmentSaveAsOnePair',
            'testTheLiveKeyCheckUsesTheEnvironmentChosenOnTheForm',
            'testTheSavedKeyNeverReachesTheSettingsPage',
            'testTheVendorNameIsPrintableAsciiOfAtMost255',
            'testApiKeyVerificationStatusCachedAcrossCallsWithinTtl',
            'testOnlyADefinitiveKeyRejectionWithholdsPaymentMethod',
            'testIsAvailableTrueOnlyWhenEnabledAndVerified',
            'testRecordlessOkResponseIsCategorisedButDoesNotWithhold',
            'testUnresolvedMerchantTermsDoNotWithholdPaymentMethod',
            'testCheckoutWindowTwoincSuppressedOnVerificationFailure',
            'testADisabledGatewayStandsCompanySearchDown',
            'testVerifyApiKeyMalformedResponseNotMiscategorizedAsNotConfigured',
            'testAdminLiveVerificationWarmsCheckoutCache',
            'testSettingsScreenVerificationDoesNotFireOnOtherAdminPages',
            'testSettingsScreenVerificationSpendsNoCallWhenTheVerdictIsCached',
            'testCachedOkStillVerifiesWhileTheMerchantIdIsUnresolved',
            'testAnEmptyMerchantIdIsNoRecordSoTheScreenStopsRetrying',
            'testSettingsScreenVerificationTimeoutIsBoundedForAPageRender',
            'testCachedStatusMissTimeoutIsShortNotAdminDefault',
            'testApiKeyNoticeElementCarriesTheClassItsColourComesFrom',
            'testTheAdminVerdictCarriesTheOneDefinitionOfADefinitiveFailure',
            'testApiKeyNoticesCarryTwoProductNameAndStatusPlaceholder',
            'testApiKeyNoticesUseOverlayProductNameNotTwo',
            'testApiKeyNoticeCatalogueWithBadPlaceholdersDegradesNotFatals',
            'testApiKeyNoticesNeverShipAnUnfillablePlaceholder',
            'testApiKeyNoticeDroppingTheStatusPlaceholderDegrades',
            'testApiKeyNoticeCopyIsTranslatedInEveryLocale',
            'testFulfilmentTriggerStatusesDefaultToCompleted',
            'testFulfilmentTriggerStatusesNormalizeWcPrefix',
            'testFulfilmentTriggerStatusHonoursMerchantConfiguredNonCompletedStatus',
            'testFulfilmentTriggerStatusDoesNotFireForUnconfiguredStatus',
            'testFulfilmentTriggerExcludesCancelledAndRefundedFromOptionsAndStoredValue',
            'testCancelledOrderNeverMisdispatchesAsFulfilmentEvenIfConfiguredAsTrigger',
            'testStatusChangeIsSentToTwoOnceOnEveryWooCommercePath',
            'testStatusChangeSendsNothingForAnUnconfiguredGateway',
            'testLegacyBulkActionReportsTheStatusChangeWithoutSendingAgain',
            'testShouldDisableSslVerifyFollowsToggleInEveryEnvironment',
            'testPaymentSubtitlePrefersMerchantFreeTextOverBrandTagline',
            'testPaymentSubtitleOfOnlyDroppedMarkupEmitsNoElement',
            'testPaymentSubtitleFallsBackToBrandTaglineWhenBlank',
            'testBrandTaglineIsEscapedAndAnEmptyResultEmitsNoElement',
            'testTaxSubtotalsRequiredWhenMerchantOptsIn',
            'testRefundTaxSubtotalsFollowTheValidateTaxSubtotalsSetting',
            'testTaxSubtotalsSettingMatchesTheOtherPlugins',
            'testOnlyThePaymentTermsFeeIsSentAsBuyerFee',
            'testTaxSubtotalsSettingIsOnByDefaultForNewInstalls',
            'testSeTaxSubtotalsBackfill',
            'testSeTaxSubtotalsBackfillDoesNotUndoAMerchantOptOut',
            'testCustomHeadersFieldIsARepeatableTable',
            'testCustomHeadersRenderMarkupIsTheAdminJsContract',
            'testCustomHeadersRenderUnderDiagnostics',
            'testCustomHeadersBrowserWarningAndTrustedProxiesHelpTextIsExact',
            'testCustomHeadersHelpTextUsesOverlayProductNameNotTwo',
            'testCustomHeadersCopyIsTranslatedInEveryLocale',
            'testCustomHeadersAllRowsSentServerSide',
            'testCustomHeadersReadPathDropsRowsTheFormWouldRefuse',
            'testCustomHeadersValidationRefusesUnusableRows',
            'testCustomHeadersValidationNormalisesAndDropsBlankRows',
            'testCustomHeadersHonouredOnTheSaveThatSetsThem',
            'testCustomHeaderNewlinesNeverReachTheHeader',
            'testCustomHeadersSurviveTheSlashedPostByteIdentically',
            'testCustomHeadersReadPathKeepsOnlyTheFirstOfADuplicatePair',
            'testCustomHeadersOverrideCarriesOnlyRowsTheSaveKeeps',
            'testAnInvalidHeaderTableHaltsTheWholeSave',
            'testTraceContextHeaderIsGatedLikeACustomValue',
            'testClearingTheHeaderTableVerifiesTheKeyWithoutIt',
            'testEveryDroppedRowIsMarkedInTheForm',
            'testCustomHeadersRedactedFromTheApiLog',
            'testLegacyFirewallTokenKeysDroppedWithNoMigration',
            'testSoleTraderTokensNeverPublishTheFirewallToken',
            'testSoleTraderTokensPublishTheFirewallTokenOnlyWhenOptedIn',
            'testSoleTraderTokensPublishOnlyFlaggedHeaderRows',
            'testApiProxyRefusesEveryCallWithoutTheCheckoutToken',
            'testApiProxyRelaysUpstreamBodyAndStatusVerbatim',
            'testApiProxyRelaysAnEmptyUpstreamBodyAsAnObject',
            'testApiProxyCompanyLookupKeepsTheIdToOnePathSegment',
            'testApiProxyCompanySearchRefusesAnEmptyCountry',
            'testPostcodeFormatFitsTheCountrysWrittenFormOrLeavesItAlone',
            'testApiProxyCompanyLookupRelaysPostcodesAsTheirCountryWritesThem',
            'testApiProxyEveryEndpointAuthenticatesWithTheApiKey',
            'testApiProxyPaymentTermsResolvesTheMerchantServerSide',
            'testApiProxyOrderIntentPostsTheDecodedBodyOrRefuses',
            'testApiProxyOrderIntentResolvesTheMerchantServerSide',
            'testCheckoutBootstrapProxiesEveryCallAndPublishesNoToken',
            'testCheckoutBootstrapPublishesTheBuyerCountryAllowlist',
            'testRateLimitAllowsTheWholeAllowanceThenRefuses',
            'testRateLimitAllowanceReturnsOnceTheWindowHasPassed',
            'testRateLimitBucketsAreSeparatePerRouteAndPerClient',
            'testRateLimitCountsRefusedRequestsSoAnAbuserCannotSitOnTheLimit',
            'testRateLimitNeverStoresTheClientAddressInTheKey',
            'testRateLimitIgnoresSpoofableProxyHeaders',
            'testRateLimitBucketsIpv6CallersByTheirPrefix',
            'testRateLimitBelievesForwardedAddressOnlyBehindAConfiguredProxy',
            'testRateLimitTakesTheRightmostNonTrustedForwardedHop',
            'testRateLimitReadsXRealIpWhenForwardedForNamesNobody',
            'testRateLimitUpgradeNoticeIsRaisedOnceAndNeverAgain',
            'testRateLimitTreatsAMalformedTrustedProxyEntryAsNoEntry',
            'testTrustedProxiesFieldRejectsUnusableEntriesAtSaveTime',
            'testRateLimitNormalisesTheSocketPeer',
            'testRateLimitCanBeTurnedOffFromDiagnostics',
            'testRateLimitRefusalLogSaysWhetherOneAddressDominates',
            'testRateLimitRefusalLogNamesADominantAddressEvenWithIncidentalCompany',
            'testRateLimitRefusalLedgerStopsCountingPastItsClientCap',
            'testRateLimitLogsOncePerWindowNotPerRefusedRequest',
            'testRateLimitLeavesTheBucketEmptyWhenTheTokenFails',
            'testCompanySearchSurvivesARealisticTypingSession',
            'testRateLimitRefusesEveryWcAjaxHandlerBeforeItReachesTheApi',
            'testRateLimitRefusesTheNonProxyHandlersToo',
            'testEveryWithholdingBranchNamesItsReasonInTheLog',
            'testTheBasketCurrencyDecidesWhetherTwoIsOffered',
            'testTheGateLogNamesWhichConditionRefused',
            'testTheHealthChecklistNamesWhyTheMethodIsAbsent',
            'testTheHealthChecklistNamesTheBrandBillingCountryGate',
            'testTheTermsNoticeCarriesTheLastAttemptAndTheFieldsToCheck',
            'testTheTermsNoticeDoesNotContradictItself',
            'testTheRowDistinguishesMalformedFromEmptyAndUnknown',
        ];
        foreach ($tests as $test) {
            self::reset();
            self::$test();
            print("PASS BrandConfigSpec::$test\n");
        }
    }


    /**
     * Every branch that withholds the method writes a line naming
     * the reason: the merchant has no other way to tell a switched-off
     * gateway from a rejected key.
     */
    /** Given a basket in some currency; When checkout asks for methods; Then Two is offered only in a currency it invoices in. */
    private static function testTheBasketCurrencyDecidesWhetherTwoIsOffered(): void
    {
        // [basket currency, offered, why]
        $cases = [
            ['NOK', true, 'Norwegian krone is invoiced'],
            ['GBP', true, 'pound sterling is invoiced'],
            ['SEK', true, 'Swedish krona is invoiced'],
            ['USD', true, 'US dollar is invoiced'],
            ['DKK', true, 'Danish krone is invoiced'],
            ['EUR', true, 'euro is invoiced'],
            ['CHF', false, 'Swiss franc is not'],
            ['PLN', false, 'Polish zloty is not'],
        ];
        foreach ($cases as [$currency, $offered, $description]) {
            $GLOBALS['__twoinc_test_currency'] = $currency;
            $GLOBALS['__twoinc_test_logs'] = [];
            WC_Twoinc::reset_withhold_log_guard();
            $gateway = new class () extends WC_Twoinc {
                public $enabled = 'yes';

                public function __construct()
                {
                    $this->id = WC_Twoinc_Brand::get('gateway_id');
                }

                public function get_api_key_verification_status()
                {
                    return ['status' => 'ok', 'code' => 200, 'body' => null];
                }
            };
            TinyAssert::same($offered, $gateway->is_available(), $description);
            $logged = implode("\n", array_column($GLOBALS['__twoinc_test_logs'], 'message'));
            TinyAssert::same(!$offered, strpos($logged, "basket currency $currency") !== false, $description . ": logged [$logged]");
        }
        unset($GLOBALS['__twoinc_test_currency']);
    }

    private static function testEveryWithholdingBranchNamesItsReasonInTheLog(): void
    {
        $make_gateway = static function (array $options, $verify_code, $record) {
            return new class ($options, $verify_code, $record) extends WC_Twoinc {
                public $enabled = 'yes';
                private $options;
                private $verify_code;
                private $record;

                public function __construct($options, $verify_code, $record)
                {
                    $this->id = WC_Twoinc_Brand::get('gateway_id');
                    $this->options = $options + ['api_key' => 'key', 'merchant_id' => '42'];
                    $this->verify_code = $verify_code;
                    $this->record = $record;
                }

                public function get_twoinc_checkout_host()
                {
                    return 'https://api.example';
                }

                public function get_option($key, $empty_value = null)
                {
                    return $this->options[$key] ?? $empty_value ?? '';
                }

                public function update_option($key, $value = '')
                {
                    $this->options[$key] = $value;
                    return true;
                }

                public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
                {
                    if (strpos($endpoint, 'verify_api_key') !== false) {
                        return $this->verify_code === 200
                            ? ['response' => ['code' => 200], 'body' => json_encode(['id' => '42'])]
                            : ['response' => ['code' => $this->verify_code], 'body' => '{}'];
                    }
                    return $this->record === null
                        ? new WP_Error('http_request_failed', 'unreachable')
                        : ['response' => ['code' => 200], 'body' => json_encode($this->record)];
                }
            };
        };

        // [gateway enabled, verify HTTP status, merchant record (null = fetch fails), log fragment, why].
        $cases = [
            ['no', 200, ['id' => '42', 'available_terms' => [30]], '"Turn on/off" is "no"',
                'a switched-off gateway names the switch'],
            ['yes', 401, ['id' => '42', 'available_terms' => [30]], 'API key verification status "invalid_key"',
                'a rejected key names the verdict'],
        ];

        foreach ($cases as [$enabled, $verify_code, $record, $fragment, $description]) {
            $GLOBALS['__twoinc_test_logs'] = [];
            $GLOBALS['__twoinc_test_transients'] = [];
            $GLOBALS['__twoinc_test_options'] = [];
            WC_Twoinc::reset_merchant_record_memo();
            WC_Twoinc::reset_withhold_log_guard();

            $gateway = $make_gateway([], $verify_code, $record);
            $gateway->enabled = $enabled;
            TinyAssert::same(false, $gateway->is_available(), $description . ': the method must be withheld');

            $logged = implode("\n", array_column($GLOBALS['__twoinc_test_logs'], 'message'));
            TinyAssert::true(strpos($logged, $fragment) !== false, $description . ": logged [$logged]");
        }

        // The checkout bootstrap withholds window.twoinc on the same two
        // conditions and is a separate silent exit.
        $GLOBALS['__twoinc_test_logs'] = [];
        $GLOBALS['__twoinc_test_transients'] = [];
        $GLOBALS['__twoinc_test_options'] = [];
        WC_Twoinc::reset_merchant_record_memo();
        WC_Twoinc::reset_withhold_log_guard();
        $GLOBALS['__twoinc_test_is_checkout'] = true;
        ob_start();
        (new WC_Twoinc_Checkout($make_gateway([], 401, null)))->inject_cart_details();
        $printed = (string) ob_get_clean();
        unset($GLOBALS['__twoinc_test_is_checkout']);
        TinyAssert::true(strpos($printed, 'window.twoinc') === false, 'the bootstrap must be withheld');
        $logged = implode("\n", array_column($GLOBALS['__twoinc_test_logs'], 'message'));
        TinyAssert::true(
            strpos($logged, 'checkout bootstrap withheld') !== false,
            "the withheld bootstrap names itself: logged [$logged]"
        );

        // An unrecognised stored surcharge method is judged in the gate, not
        // in is_available(), and fails closed the same way.
        $GLOBALS['__twoinc_test_logs'] = [];
        WC_Twoinc::reset_withhold_log_guard();
        WC()->cart = new StubCart(1000.0);
        WC()->customer = new StubCustomer('NL');
        $gateway = $make_gateway(['surcharge_type' => 'not-a-method'], 200, ['id' => '42', 'available_terms' => [30]]);
        $gateways = [$gateway->id => 'gw'];
        TinyAssert::true(
            !isset($gateway->apply_brand_availability_gate($gateways)[$gateway->id]),
            'an unrecognised stored surcharge method withholds the method'
        );
        $logged = implode("\n", array_column($GLOBALS['__twoinc_test_logs'], 'message'));
        TinyAssert::true(
            strpos($logged, 'surcharge cannot be priced in checkout currency') !== false,
            "an unpriceable surcharge names itself: logged [$logged]"
        );
    }

    /**
     * Four conditions shared one log line that dumped the basket
     * without saying which of them refused.
     */
    private static function testTheGateLogNamesWhichConditionRefused(): void
    {
        self::useTestbrand();
        $GLOBALS['__twoinc_test_currency'] = 'EUR';

        $make_gateway = static function ($platform_minimum, $buyer_countries, $merchant_minimum) {
            return new class ($platform_minimum, $buyer_countries, $merchant_minimum) extends WC_Twoinc {
                private $platform_minimum;
                private $buyer_countries;
                private $merchant_minimum;

                public function __construct($platform_minimum, $buyer_countries, $merchant_minimum)
                {
                    $this->id = WC_Twoinc_Brand::get('gateway_id');
                    $this->platform_minimum = $platform_minimum;
                    $this->buyer_countries = $buyer_countries;
                    $this->merchant_minimum = $merchant_minimum;
                }

                public function get_platform_minimum_order()
                {
                    return $this->platform_minimum;
                }

                public function get_supported_buyer_countries()
                {
                    return $this->buyer_countries;
                }

                public function get_merchant_minimum_order()
                {
                    return $this->merchant_minimum;
                }

                public function get_merchant_available_terms(): array
                {
                    return [30];
                }
            };
        };

        $eur250 = ['amount' => 250.0, 'currency' => 'EUR', 'basis' => 'net'];
        $eur500 = ['amount' => 500.0, 'currency' => 'EUR', 'basis' => 'net'];

        // [basket total, billing country, platform min, buyer allowlist, merchant min, log fragment, why].
        $cases = [
            [100.0, 'NL', $eur250, null, null, 'basket below the minimum order value set for your account',
                'the platform floor names itself'],
            [1000.0, 'DE', null, null, null, 'billing country not one this store offers the payment method in',
                'the brand billing-country gate names itself'],
            [1000.0, 'NL', null, ['GB'], null, 'buyer country not one your account may sell to',
                'the merchant allowlist names itself'],
            [100.0, 'NL', null, null, $eur500, 'basket below the Minimum order value in these settings',
                'the merchant own minimum names its own admin field'],
        ];

        foreach ($cases as [$total, $country, $platform, $allowlist, $merchant, $fragment, $description]) {
            $GLOBALS['__twoinc_test_logs'] = [];
            WC_Twoinc::reset_withhold_log_guard();
            WC()->cart = new StubCart($total);
            WC()->customer = new StubCustomer($country);

            $gateway = $make_gateway($platform, $allowlist, $merchant);
            $gateways = [$gateway->id => 'gw'];
            TinyAssert::true(
                !isset($gateway->apply_brand_availability_gate($gateways)[$gateway->id]),
                $description . ': the method must be withheld'
            );

            $logged = implode("\n", array_column($GLOBALS['__twoinc_test_logs'], 'message'));
            TinyAssert::true(strpos($logged, $fragment) !== false, $description . ": logged [$logged]");
        }
    }

    /**
     * The settings page answers "why is it not in my checkout?"
     * without a log file.
     */
    private static function testTheHealthChecklistNamesWhyTheMethodIsAbsent(): void
    {
        $make_gateway = static function (
            array $options,
            $verify_code,
            $buyer_countries,
            $platform_minimum,
            $merchant_minimum = null,
            $terms_state = 'resolved'
        ) {
            return new class (
                $options,
                $verify_code,
                $buyer_countries,
                $platform_minimum,
                $merchant_minimum,
                $terms_state
            ) extends WC_Twoinc {
                public $enabled = 'yes';
                private $options;
                private $verify_code;
                private $buyer_countries;
                private $platform_minimum;
                private $merchant_minimum;
                private $terms_state;

                public function __construct(
                    $options,
                    $verify_code,
                    $buyer_countries,
                    $platform_minimum,
                    $merchant_minimum,
                    $terms_state
                ) {
                    $this->id = WC_Twoinc_Brand::get('gateway_id');
                    $this->options = $options + ['api_key' => 'key', 'merchant_id' => '42'];
                    $this->verify_code = $verify_code;
                    $this->buyer_countries = $buyer_countries;
                    $this->platform_minimum = $platform_minimum;
                    $this->merchant_minimum = $merchant_minimum;
                    $this->terms_state = $terms_state;
                }

                public function get_merchant_minimum_order()
                {
                    return $this->merchant_minimum;
                }

                public function get_merchant_terms_state(): array
                {
                    return [
                        'state' => $this->terms_state,
                        'reason' => null,
                        'code' => null,
                        'checked_on' => 0,
                        'attempted_on' => 0,
                        'count' => $this->terms_state === 'resolved' ? 1 : 0,
                        // Both freshness keys: the display reads both.
                        'stale' => $this->terms_state !== 'resolved',
                        'refresh_failed' => $this->terms_state === 'fetch_failed',
                    ];
                }

                public function get_twoinc_checkout_host()
                {
                    return 'https://api.example';
                }

                public function get_option($key, $empty_value = null)
                {
                    return $this->options[$key] ?? $empty_value ?? '';
                }

                public function get_supported_buyer_countries()
                {
                    return $this->buyer_countries;
                }

                public function get_platform_minimum_order()
                {
                    return $this->platform_minimum;
                }

                public function get_merchant_available_terms(): array
                {
                    return [30];
                }

                public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
                {
                    return $this->verify_code === 200
                        ? ['response' => ['code' => 200], 'body' => json_encode(['id' => '42'])]
                        : ['response' => ['code' => $this->verify_code], 'body' => '{}'];
                }
            };
        };

        $eur250 = ['amount' => 250.0, 'currency' => 'EUR', 'basis' => 'net'];

        $gbp1000 = ['amount' => 1000.0, 'currency' => 'GBP', 'basis' => 'gross'];

        // [gateway enabled, options, verify HTTP status, buyer allowlist, platform min,
        //  merchant min, terms state, expected row fragment, why].
        $cases = [
            ['no', [], 200, null, null, null, 'resolved',
                'Not shown at checkout — the payment method is disabled. Check "Turn on/off".',
                'the switched-off method names the switch'],
            ['yes', ['api_key' => ''], 200, null, null, null, 'resolved',
                'no API key is saved. Check "Two API key".',
                'an unconfigured install is not a rejected key'],
            ['yes', [], 401, null, null, null, 'resolved',
                'the API key was rejected. Check "Two API key" and "Environment".',
                'a definitive rejection names both fields'],
            ['yes', [], 503, null, null, null, 'resolved',
                'Shown at checkout',
                'a transient verdict falls through to the cached record and withholds nothing'],
            ['yes', ['surcharge_type' => 'not-a-method'], 200, null, null, null, 'resolved',
                'the saved surcharge method is not recognised. Check "Surcharge method".',
                'an unrecognised stored surcharge method names its own admin field'],
            ['yes', [], 200, [], null, null, 'resolved',
                'no buyer countries are currently enabled for your account',
                'an empty allowlist hides the method for every buyer, which no local field explains'],
            ['yes', ['surcharge_type' => 'percentage'], 200, null, null, null, 'resolved',
                'hidden for baskets in a currency the buyer surcharge cannot be priced in',
                'whether the fee can be priced depends on the basket currency, so it is a constraint'],
            ['yes', [], 200, null, null, null, 'none_offered',
                'Shown at checkout',
                "the companion ruling offers the tile with an empty term set"],
            ['yes', [], 200, null, null, null, 'fetch_failed',
                'Shown at checkout',
                'and a failed terms read withholds nothing either'],
            ['yes', [], 200, ['NL'], null, null, 'resolved',
                'offered only to buyers in NL',
                'a populated allowlist withholds from every other buyer, which no local field explains'],
            ['yes', [], 200, null, $eur250, null, 'resolved',
                'Shown at checkout — hidden for baskets below 250.00 EUR (excluding tax)',
                'the basket-dependent gate is named as a constraint, not as the current state'],
            ['yes', [], 200, null, null, $gbp1000, 'resolved',
                'hidden for baskets below 1000.00 GBP (including tax)',
                'the merchant own floor binds even with no platform floor'],
            ['yes', [], 200, null, $eur250, $gbp1000, 'resolved',
                '250.00 EUR (excluding tax) or 1000.00 GBP (including tax)',
                'two floors in different currencies cannot be reduced to one, so both are named'],
            ['yes', [], 200, null, $eur250, ['amount' => 500.0, 'currency' => 'EUR', 'basis' => 'net'], 'resolved',
                'hidden for baskets below 500.00 EUR (excluding tax)',
                'same currency and basis is one floor - naming both would state a bar that never binds'],
        ];

        foreach ($cases as $case) {
            list(
                $enabled, $options, $verify_code, $allowlist, $minimum, $merchant_minimum, $terms_state,
                $fragment, $description
            ) = $case;
            $GLOBALS['__twoinc_test_transients'] = [];
            $gateway = $make_gateway(
                $options,
                $verify_code,
                $allowlist,
                $minimum,
                $merchant_minimum,
                $terms_state
            );
            $gateway->enabled = $enabled;

            $html = $gateway->generate_two_health_checklist_html('health_checklist', ['title' => 'Install health']);

            TinyAssert::true(
                strpos($html, 'Payment method at checkout') !== false,
                $description . ': the row must be rendered'
            );
            TinyAssert::true(
                strpos($html, htmlspecialchars($fragment, ENT_QUOTES)) !== false,
                $description . ": rendered [$html]"
            );
        }
    }

    /**
     * A brand overlay that restricts billing countries withholds the
     * method for every other buyer, and no local setting says so.
     */
    private static function testTheHealthChecklistNamesTheBrandBillingCountryGate(): void
    {
        self::useTestbrand();
        $gateway = new class () extends WC_Twoinc {
            public $enabled = 'yes';

            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_merchant_available_terms(): array
            {
                return [30];
            }

            public function get_option($key, $empty_value = null)
            {
                if ($key === 'payment_terms_days') {
                    return [30];
                }
                return $key === 'api_key' ? 'key' : ($empty_value ?? '');
            }

            public function get_supported_buyer_countries()
            {
                return null;
            }

            public function get_platform_minimum_order()
            {
                return null;
            }

            public function get_merchant_minimum_order()
            {
                return null;
            }

            public function get_merchant_terms_state(): array
            {
                return [
                    'state' => 'resolved',
                    'reason' => null,
                    'code' => null,
                    'checked_on' => 0,
                    'attempted_on' => 0,
                    'count' => 1,
                    'stale' => false,
                    'refresh_failed' => false,
                ];
            }

            public function get_api_key_verification_status()
            {
                return ['status' => 'ok', 'code' => 200, 'body' => []];
            }
        };

        $html = $gateway->generate_two_health_checklist_html('health_checklist', ['title' => 'Install health']);

        TinyAssert::true(
            strpos($html, 'offered only to buyers billed in NL') !== false,
            "the brand allowlist must be named as a constraint: rendered [$html]"
        );
    }

    /**
     * A malformed buyer-country payload is a contract break, not a
     * deliberate empty allowlist, and an unfetched profile has an unknown
     * floor rather than none.
     */
    private static function testTheRowDistinguishesMalformedFromEmptyAndUnknown(): void
    {
        $make = static function (?array $countriesRaw, bool $recordFetched) {
            $GLOBALS['__twoinc_test_options'] = [];
            if ($countriesRaw !== null) {
                WC_Twoinc::expose_store_supported_buyer_countries($countriesRaw);
            }
            if ($recordFetched) {
                $GLOBALS['__twoinc_test_options'][
                    WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on')
                ] = 1757000000;
            }

            return new class () extends WC_Twoinc {
                public $enabled = 'yes';

                public function __construct()
                {
                    $this->id = WC_Twoinc_Brand::get('gateway_id');
                }

                public function get_option($key, $empty_value = null)
                {
                    return $key === 'api_key' ? 'key' : ($empty_value ?? '');
                }

                public function get_api_key_verification_status()
                {
                    return ['status' => 'ok', 'code' => 200, 'body' => []];
                }

                public function get_merchant_id()
                {
                    return '42';
                }

                /** The stored options are the fixture; no refresh is wanted. */
                public function refresh_merchant_record_caches(bool $force = false): bool
                {
                    return true;
                }

                public function get_platform_minimum_order()
                {
                    return null;
                }

                public function get_merchant_minimum_order()
                {
                    return null;
                }
            };
        };

        // [raw supported_buyer_countries, record fetched, expected fragment, why].
        $cases = [
            [['supported_buyer_countries' => 'not-a-list'], true,
                'the buyer countries on your account could not be read',
                'an unreadable payload is not a deliberate restriction'],
            [['supported_buyer_countries' => []], true,
                'no buyer countries are currently enabled for your account',
                'an explicit empty list is a deliberate restriction'],
            [null, false,
                'minimum order value not known until your profile refreshes',
                'a profile that has never been fetched has an unknown floor, not none'],
        ];

        foreach ($cases as [$raw, $fetched, $fragment, $description]) {
            $gateway = $make($raw, $fetched);
            $html = $gateway->generate_two_health_checklist_html('health_checklist', ['title' => 'Install health']);
            TinyAssert::true(
                strpos($html, htmlspecialchars($fragment, ENT_QUOTES)) !== false,
                $description . ': rendered ' . $html
            );
        }
    }

    /**
     * An install upgraded before the attempt stamp existed has
     * a successful read to report, so "no attempt" would contradict it, and a
     * shop with no key saved has nothing to retry.
     */
    private static function testTheTermsNoticeDoesNotContradictItself(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public $options = ['api_key' => 'key'];

            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function get_merchant_available_terms(): array
            {
                return [];
            }
        };

        // A read succeeded once, but no attempt stamp was ever written.
        $GLOBALS['__twoinc_test_options'] = [
            WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on') => 1757000000,
            WC_Twoinc_Brand::prefixed_name('merchant_available_terms') => '[]',
        ];
        $notice = $gateway->get_merchant_terms_notice();
        TinyAssert::true(
            strpos($notice, 'No attempt has been made yet.') === false,
            'a successful read must not sit beside "no attempt": ' . $notice
        );

        // No key saved: the fields to check are named, but there is no retry.
        $gateway->options = ['api_key' => ''];
        $GLOBALS['__twoinc_test_options'] = [];
        $notice = $gateway->get_merchant_terms_notice();
        TinyAssert::true(
            strpos($notice, 'API key" and "Environment" settings') !== false,
            'an unconfigured shop is still told which fields to check: ' . $notice
        );
        TinyAssert::true(
            strpos($notice, 'retries by itself') === false,
            'there is nothing to retry without a key: ' . $notice
        );
    }

    /**
     * An unresolved term set left the merchant with a cause but no
     * time and no field to act on.
     */
    private static function testTheTermsNoticeCarriesTheLastAttemptAndTheFieldsToCheck(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_option($key, $empty_value = null)
            {
                return $key === 'api_key' ? 'key' : ($empty_value ?? '');
            }

            public function get_merchant_available_terms(): array
            {
                return [];
            }
        };

        $attempted = 1757000000;
        // [recorded error, attempt stamp, expected fragment, why].
        $cases = [
            [
                ['status' => 'unreachable', 'code' => null, 'at' => $attempted],
                0,
                'The last attempt was on ',
                'a recorded failure supplies the attempt time',
            ],
            [
                false,
                $attempted,
                'The last attempt was on ',
                'the attempt stamp answers when no cause was recorded',
            ],
            [
                false,
                0,
                'No attempt has been made yet.',
                'never having tried is stated rather than left blank',
            ],
        ];

        foreach ($cases as [$error, $stamp, $fragment, $description]) {
            $GLOBALS['__twoinc_test_options'] = [];
            if ($error !== false) {
                $GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_record_last_error')] = $error;
            }
            if ($stamp > 0) {
                $GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_record_attempted_on')] = $stamp;
            }

            $notice = $gateway->get_merchant_terms_notice();

            TinyAssert::true(strpos($notice, $fragment) !== false, $description . ": notice [$notice]");
            TinyAssert::true(
                strpos($notice, 'API key" and "Environment" settings') !== false,
                $description . ': a failed read names the fields to check'
            );
        }
    }

    private static function reset(): void
    {
        WC_Twoinc_Brand::reset();
        putenv('TWO_BRAND_CODE');
        unset($GLOBALS['__twoinc_test_currency']);
        unset($GLOBALS['__twoinc_test_price_decimals']);
        // The STORE currency is a separate global from the ACTIVE one
        // (bootstrap.php stubs get_option('woocommerce_currency') and
        // get_woocommerce_currency() independently), and it was never reset
        // here. The whole suite runs in one process, so a test that set it
        // and then failed an assertion before its own unset leaked a
        // non-default store currency into every test after it — turning one
        // failure into a cascade in unrelated specs. Reset both together.
        unset($GLOBALS['__twoinc_test_store_currency']);
        unset($GLOBALS['__twoinc_test_base_country']);
        unset($GLOBALS['test_home_url']);
        // Developer host overrides (TWO-40). Real process env vars, so a
        // test that sets one and then fails an assertion before its own
        // cleanup would leak it into every test after it.
        foreach (WC_Twoinc_Helper::DEV_HOST_ENV_VARS as $var) {
            putenv($var);
        }
        $GLOBALS['__twoinc_test_options'] = [];
        unset($_POST[WC_Twoinc_Payment_Terms::TERM_FIELD]);
        WC_Twoinc_Payment_Terms::reset_fee_cache();
        WC_Twoinc_Sole_Trader::reset_cache();
        WC_Twoinc::reset_merchant_record_memo();
        WC_Twoinc::reset_withhold_log_guard();
        WC_Twoinc_FX::reset_request_cache();
        unset($GLOBALS['__twoinc_test_translations']);
        $GLOBALS['__twoinc_test_transients'] = [];
        // Site timezone and the WP-Cron store, so a failing spec cannot leak either into later tests.
        unset($GLOBALS['__twoinc_test_timezone'], $GLOBALS['__twoinc_test_option_write_fails']);
        $GLOBALS['__twoinc_test_cron'] = [];
        $GLOBALS['__twoinc_test_logs'] = [];
        $GLOBALS['__twoinc_test_notices'] = [];
        $GLOBALS['__twoinc_test_http_calls'] = [];
        $GLOBALS['__twoinc_test_admin_messages'] = [];
        $GLOBALS['__twoinc_test_admin_errors'] = [];
        unset($GLOBALS['__twoinc_test_http_response'], $GLOBALS['__twoinc_test_ajax_referer_ok']);
        $GLOBALS['__twoinc_test_as_scheduled'] = [];
        $GLOBALS['__twoinc_test_as_schedule_calls'] = [];
        WC()->cart = null;
        WC()->customer = null;
        WC()->session = null;
        unset($GLOBALS['__twoinc_test_tax_classes'], $GLOBALS['__twoinc_test_tax_rates'], $GLOBALS['__twoinc_test_find_rates'], $GLOBALS['__twoinc_test_find_rates_args'], $GLOBALS['__twoinc_test_display_incl_tax']);
        unset($GLOBALS['__twoinc_test_located_template']);
        remove_all_filters('woocommerce_locate_template');
        foreach (['twoinc_brand_file', 'twoinc_checkout_fields', 'twoinc_confirmation_url', 'twoinc_order_payload', 'twoinc_payment_terms_line', 'two_order_create', 'twoinc_payment_validation_error', 'twoinc_sole_trader_signup_url', 'twoinc_shipping_details'] as $tag) {
            remove_all_filters($tag);
        }
    }

    /**
     * Gateway instance with only the brand-derived id set — the full
     * constructor needs a WooCommerce install. The API-resolved platform
     * minimum and buyer-country allowlist are injected per test; null =
     * none configured.
     */
    private static function gateway(?array $platform_minimum = null, ?array $buyer_countries = null): WC_Twoinc
    {
        return new class ($platform_minimum, $buyer_countries) extends WC_Twoinc {
            private $test_platform_minimum;

            private $test_buyer_countries;

            public function __construct($platform_minimum = null, $buyer_countries = null)
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
                $this->test_platform_minimum = $platform_minimum;
                $this->test_buyer_countries = $buyer_countries;
            }

            public function get_platform_minimum_order()
            {
                return $this->test_platform_minimum;
            }

            public function get_supported_buyer_countries()
            {
                return $this->test_buyer_countries;
            }

            public function get_merchant_available_terms(): array
            {
                // A typical resolved merchant record (TWO-24812); the fetch/
                // cache protocol has its own dedicated test.
                return [14, 30, 60, 90];
            }
        };
    }

    private const EUR_250_NET = ['amount' => 250.0, 'currency' => 'EUR', 'basis' => 'net'];

    private static function useTestbrand(): void
    {
        add_filter('twoinc_brand_file', static function ($file) {
            return __DIR__ . '/fixtures/testbrand.php';
        });
    }

    private static function composeOrder(): array
    {
        return WC_Twoinc_Helper::compose_twoinc_order(
            new StubOrder(),
            'test-order-reference',
            '912345678',
            'IT',
            'Project X',
            '',
            []
        );
    }

    /**
     * The payment method title is the merchant's configured Title
     * verbatim: no term length appended and no placeholder substitution, which
     * is what the Magento, Magento Hyva and PrestaShop tiles do.
     */
    private static function testCheckoutTitleRendersConfiguredValueVerbatim(): void
    {
        $cases = [
            ['Business invoice', 'Business invoice', 'the configured title is rendered verbatim, with no term length appended'],
            ['Business invoice - 30 days', 'Business invoice - 30 days', 'a merchant who wants a day count in the title keeps it'],
            ['Business invoice - %s days', 'Business invoice - %s days', 'a placeholder is literal text, not a substitution site'],
            ['5% on invoice', '5% on invoice', 'a literal percent survives'],
            ['Faktura & "kredit" <30 dagar>', 'Faktura & "kredit" <30 dagar>', 'quotes, ampersands and angle brackets reach core unaltered'],
            ['   ', 'Business invoice', 'a whitespace-only title falls back to the default title'],
            ['', 'Business invoice', 'an empty title falls back to the default title'],
            [null, 'Business invoice', 'a shop that never saved the setting gets the default title'],
            ['', 'Bedriftsfaktura', 'the default title is in the shop\'s language', ['Business invoice' => 'Bedriftsfaktura']],
        ];

        foreach ($cases as $case) {
            [$stored, $expected, $description] = $case;
            $GLOBALS['__twoinc_test_translations'] = $case[3] ?? [];
            $gateway = self::save_gateway(true);
            $gateway->init_form_fields();
            $GLOBALS['__twoinc_test_options'][$gateway->get_option_key()] = $stored === null
                ? []
                : ['title' => $stored];
            $gateway->init_settings();

            TinyAssert::same($expected, $gateway->get_pay_title(), $description);
        }
        $GLOBALS['__twoinc_test_translations'] = [];
        $fresh = self::save_gateway(true);
        $fresh->init_form_fields();
        TinyAssert::same(['', 'Business invoice'], [$fresh->form_fields['title']['default'], $fresh->form_fields['title']['placeholder']], 'nothing is stored as the title at install; the field shows the default as its placeholder');
    }

    /**
     * Given a title an earlier version stored at install in English; When the
     * plugin loads once; Then it is cleared so the default shows in the shop's
     * language, and nothing else is touched (TWO-27109).
     */
    private static function testTheEnglishInstallTitleIsClearedOnce(): void
    {
        $option_key = 'woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings';
        $done = WC_Twoinc_Brand::prefixed_name('english_install_title_cleared');
        // [saved title (null: no settings row), already done, title after, why]
        $cases = [
            ['Pay with Tillit', false, '', 'the oldest install title'],
            ['Pay in 15 days with invoice', false, '', 'the 15-day install title'],
            ['Business invoice 30 days', false, '', 'the 30-day install title'],
            ['Business invoice %s days', false, '', 'the placeholder install title'],
            ['Business invoice - %s days', false, '', 'the dashed placeholder install title'],
            ['Business invoice', false, '', 'the latest install title'],
            ['Business invoice ', false, 'Business invoice ', 'only an exact match: a trailing space is an edit'],
            ['business invoice', false, 'business invoice', 'only an exact match: case is an edit'],
            ['Faktura', false, 'Faktura', 'a merchant title is kept'],
            ['Business invoice', true, 'Business invoice', 'once done, a default title typed later is kept'],
            [null, false, null, 'a fresh install has nothing to clear and gains no settings row'],
        ];
        foreach ($cases as [$title, $already, $want, $description]) {
            $GLOBALS['__twoinc_test_options'] = $already ? [$done => '1'] : [];
            if ($title !== null) {
                $GLOBALS['__twoinc_test_options'][$option_key] = ['title' => $title, 'payment_subtitle' => 'Receive the invoice via EHF and PDF'];
            }
            new WC_Twoinc();
            new WC_Twoinc();
            $row = get_option($option_key, null);
            TinyAssert::same($want, is_array($row) ? ($row['title'] ?? null) : null, $description);
            if ($title !== null) {
                TinyAssert::same('Receive the invoice via EHF and PDF', $row['payment_subtitle'] ?? null, $description . ': the subtitle is never touched');
            }
            TinyAssert::same('1', get_option($done), $description . ': marked done');
        }
        $GLOBALS['__twoinc_test_options'] = [];
    }

    /**
     * A shop that never saved a term selection offers the account's default
     * term, the one its orders were booked on, so the refusal of an empty
     * offered set does not turn it away (TWO-27109).
     */
    private static function testAShopThatNeverChoseTermsOffersItsDefaultTerm(): void
    {
        $option_key = 'woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings';
        $absent = 'absent';
        // [settings row (null: none), record read, account default, offered, selection after, logged, why]
        $cases = [
            [['title' => 'Faktura'], true, 30, [14, 30, 60], [30], false, 'never saved: the default term is ticked'],
            [null, true, 30, [14, 30], [30], false, 'a fresh install that never opened the settings: the same'],
            [['api_key' => 'key', 'payment_terms_days' => []], true, 30, [14, 30], [30], false, 'the [] a first key save stores before the record is read is not a choice'],
            [['merchant_id' => 'mid', 'payment_terms_days' => ''], true, 30, [14, 30], [30], false, 'nor is the blank WooCommerce persists from its own read of the unset field'],
            [['payment_terms_days' => [60]], true, 30, [30, 60], [60], false, 'an existing selection is kept'],
            [['payment_terms_custom_days' => '45'], true, 30, [30, 45], $absent, false, 'a custom term is a selection too'],
            [['title' => 'Faktura'], true, 45, [14, 30], $absent, true, 'a default Two does not offer: nothing ticked, and the log says so'],
            [['title' => 'Faktura'], true, 0, [14, 30], $absent, true, 'no account default: nothing ticked, and the log says so'],
            [['title' => 'Faktura'], false, 30, [14, 30], $absent, false, 'the record not read yet: nothing judged'],
        ];
        foreach ($cases as [$row, $read, $default, $offered, $want, $logged, $description]) {
            $GLOBALS['__twoinc_test_options'] = [
                // Past the upgrade's one-time drop of a made-up default, covered by the row below.
                WC_Twoinc_Brand::prefixed_name('merchant_due_in_days_dropped') => 'yes',
                WC_Twoinc_Brand::prefixed_name('merchant_due_in_days') => $default,
                WC_Twoinc_Brand::prefixed_name('merchant_available_terms') => json_encode($offered),
            ];
            if ($read) {
                $GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on')] = time();
            }
            if ($row !== null) {
                $GLOBALS['__twoinc_test_options'][$option_key] = $row;
            }
            $GLOBALS['__twoinc_test_logs'] = [];
            new WC_Twoinc();
            new WC_Twoinc();
            $after = get_option($option_key, null);
            $selection = is_array($after) && array_key_exists('payment_terms_days', $after) ? $after['payment_terms_days'] : $absent;
            TinyAssert::same($want, $selection, $description);
            $warnings = array_values(array_filter(array_column($GLOBALS['__twoinc_test_logs'], 'message'), static function ($m) {
                return strpos($m, 'No payment term is ticked') !== false;
            }));
            TinyAssert::same($logged ? 1 : 0, count($warnings), $description . ': logged once at most');
        }

        // With no API key saved the read cannot run, so nothing is queued, on any request.
        $GLOBALS['__twoinc_test_options'] = [
            $option_key => ['title' => 'Faktura'],
            WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on') => time(),
            WC_Twoinc_Brand::prefixed_name('merchant_due_in_days_dropped') => 'yes',
        ];
        $GLOBALS['__twoinc_test_as_schedule_calls'] = [];
        $GLOBALS['__twoinc_test_as_scheduled'] = [];
        new WC_Twoinc();
        TinyAssert::same([], $GLOBALS['__twoinc_test_as_schedule_calls'], 'no key: no background read is queued');

        // The upgrade itself: its one-time drop leaves no default, so the record is read again at once.
        $GLOBALS['__twoinc_test_options'] = [
            $option_key => ['api_key' => 'key', 'merchant_id' => 'mid'],
            WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on') => time(),
            WC_Twoinc_Brand::prefixed_name('merchant_due_in_days') => 14,
            WC_Twoinc_Brand::prefixed_name('merchant_available_terms') => json_encode([14, 30]),
        ];
        $GLOBALS['__twoinc_test_http_response'] = ['response' => ['code' => 200], 'body' => json_encode(['id' => 'mid', 'due_in_days' => 30, 'available_terms' => [14, 30]])];
        $GLOBALS['__twoinc_test_http_calls'] = [];
        $GLOBALS['__twoinc_test_as_schedule_calls'] = [];
        $GLOBALS['__twoinc_test_as_scheduled'] = [];
        WC_Twoinc::reset_merchant_record_memo();
        new WC_Twoinc();
        new WC_Twoinc();
        TinyAssert::same([], $GLOBALS['__twoinc_test_http_calls'], 'the request that builds the gateway, perhaps a buyer\'s, fetches nothing');
        TinyAssert::same(
            [['hook' => WC_Twoinc::merchant_record_refresh_hook(), 'unique' => true, 'async' => true]],
            $GLOBALS['__twoinc_test_as_schedule_calls'],
            'the record is read again in the background, queued once'
        );
        TinyAssert::same(null, get_option($option_key)['payment_terms_days'] ?? null, 'nothing is ticked on the dropped default');
        WC_Twoinc::reset_merchant_record_memo();
        (new WC_Twoinc())->refresh_merchant_record_caches(true);
        TinyAssert::same([30], get_option($option_key)['payment_terms_days'] ?? null, 'the background read ticks the default the record gives, not the one dropped');
        unset($GLOBALS['__twoinc_test_http_response']);
        $GLOBALS['__twoinc_test_as_scheduled'] = [];

        // The lazy path: the first merchant record read seeds the shop that has none.
        $GLOBALS['__twoinc_test_options'] = [$option_key => ['api_key' => 'key', 'merchant_id' => 'mid']];
        WC_Twoinc::reset_merchant_record_memo();
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
                $this->init_settings();
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                return ['response' => ['code' => 200], 'body' => json_encode(['id' => 'mid', 'due_in_days' => 30, 'available_terms' => [14, 30]])];
            }
        };
        TinyAssert::same(true, $gateway->refresh_merchant_record_caches(true), 'the record is read');
        TinyAssert::same([30], get_option($option_key)['payment_terms_days'] ?? null, 'the first record read ticks the default term');
        TinyAssert::same([30], WC_Twoinc_Payment_Terms::get_available_terms($gateway), 'and it is offered at once');
        WC_Twoinc::reset_merchant_record_memo();
        $GLOBALS['__twoinc_test_options'] = [];
    }

    private static function testBrandLoaderReturnsTwoDefaults(): void
    {
        TinyAssert::same('two', WC_Twoinc_Brand::get('code'));
        TinyAssert::same('Two', WC_Twoinc_Brand::get('product_name'));
        TinyAssert::same('Two', WC_Twoinc_Brand::get('provider'));
        TinyAssert::same('https://portal.two.inc/auth/merchant/signup', WC_Twoinc_Brand::get('sign_up_url'));
        TinyAssert::same(WC_TWOINC_PLUGIN_URL . 'assets/images/two-logo.svg', WC_Twoinc_Brand::get('logo_url'));
        TinyAssert::same('Business invoice', WC_Twoinc_Brand::get('title_default'));
        // Two ships no checkout tagline; an overlay supplies its FAQ URL.
        TinyAssert::same(null, WC_Twoinc_Brand::get('checkout_subtitle_faq_url'));
        TinyAssert::same('integration@two.inc', WC_Twoinc_Brand::get('production_key_contact_email'));
        TinyAssert::same(null, WC_Twoinc_Brand::get('not_a_key'));
    }

    private static function testGatewayIdAndMetaIdentityUnchanged(): void
    {
        // BC pin: live installs key payment-method associations on this id
        TinyAssert::same('woocommerce-gateway-tillit', WC_Twoinc_Brand::get('gateway_id'));
    }

    private static function testConstantsMatchBrandConfig(): void
    {
        // The constants stay for BC; they must not drift from the brand
        // config the runtime now reads.
        TinyAssert::same(WC_Twoinc::PROVIDER, WC_Twoinc_Brand::get('provider'));
        TinyAssert::same(WC_Twoinc::PROVIDER_FULL_NAME, WC_Twoinc_Brand::get('provider_full_name'));
        TinyAssert::same(WC_Twoinc::PRODUCT_NAME, WC_Twoinc_Brand::get('product_name'));
        // Constant name keeps its BC spelling; the brand key uses the
        // cross-plugin canonical sign_up_url (Magento's spelling)
        TinyAssert::same(WC_Twoinc::MERCHANT_SIGNUP_URL, WC_Twoinc_Brand::get('sign_up_url'));
        TinyAssert::same(WC_Twoinc::ALERT_EMAIL_ADDRESS, WC_Twoinc_Brand::get('alert_email_address'));
    }

    private static function testBrandFileFilterMergesOverDefaults(): void
    {
        add_filter('twoinc_brand_file', static function ($file) {
            return __DIR__ . '/fixtures/testbrand.php';
        });

        TinyAssert::same('testbrand', WC_Twoinc_Brand::get('code'));
        TinyAssert::same('Testbrand', WC_Twoinc_Brand::get('product_name'));
        TinyAssert::same('woocommerce-gateway-testbrand', WC_Twoinc_Brand::get('gateway_id'));
        // Keys the overlay does not declare fall through to Two defaults
        TinyAssert::same('Two', WC_Twoinc_Brand::get('provider'));
    }

    private static function testEnvVarCannotEscapeBrandsDirectory(): void
    {
        // basename() confines the env override to brands/; a traversal
        // attempt resolves to a missing file and the defaults load.
        putenv('TWO_BRAND_CODE=../tests/unit/fixtures/testbrand');

        TinyAssert::same('two', WC_Twoinc_Brand::get('code'));
    }

    private static function testCheckoutFieldsHookFires(): void
    {
        add_filter('twoinc_checkout_fields', static function ($fields) {
            $fields['billing']['billing_vendor_name'] = ['type' => 'text'];
            return $fields;
        });

        $checkout = new WC_Twoinc_Checkout(null);
        $fields = $checkout->apply_brand_checkout_fields(['billing' => []]);

        TinyAssert::true(isset($fields['billing']['billing_vendor_name']));
    }

    /**
     * The optional invoice-email field must carry no hint of its own
     * (TWO-25287) — the "only for invoices sent by <brand>" copy was never
     * asked for, and the sibling optional fields (PO number, project,
     * department) have never had one. Same removal as the PrestaShop
     * counterpart, TWO-25281.
     */
    private static function testInvoiceEmailFieldHasNoPlaceholder(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_option($key, $empty_value = null)
            {
                return $key === 'add_field_invoice_email' ? 'yes' : '';
            }
        };

        $checkout = new WC_Twoinc_Checkout($gateway);
        $fields = $checkout->update_company_fields(['billing' => []]);

        TinyAssert::true(
            isset($fields['billing']['invoice_email']),
            'invoice_email field must still be added when the option is on'
        );
        TinyAssert::true(
            !array_key_exists('placeholder', $fields['billing']['invoice_email']),
            'invoice_email must not define a placeholder'
        );
    }

    /**
     * The desired checkout field order: name -> country -> company
     * -> native address fields -> phone/email -> every optional field at the
     * bottom. The optional fields must land after phone/email (WC's native
     * priorities 100/110) regardless of company's own priority, so they
     * can't drift back up if company's position ever changes.
     */
    private static function testFieldPrioritiesMatchDesiredCheckoutOrder(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_option($key, $empty_value = null)
            {
                $enabled = [
                    'add_field_invoice_email',
                    'add_field_purchase_order_number',
                    'add_field_project',
                    'add_field_department',
                ];
                return in_array($key, $enabled, true) ? 'yes' : '';
            }

            public function get_enable_company_search()
            {
                return 'yes';
            }
        };

        $checkout = new WC_Twoinc_Checkout($gateway);

        $fields = [
            'billing' => [
                'billing_first_name' => ['priority' => 10],
                'billing_last_name' => ['priority' => 20],
                'billing_company' => ['priority' => 30],
                'billing_address_1' => ['priority' => 50],
                'billing_address_2' => ['priority' => 60],
                'billing_city' => ['priority' => 70],
                'billing_postcode' => ['priority' => 90],
                'billing_phone' => ['priority' => 100],
                'billing_email' => ['priority' => 110],
            ],
        ];

        $fields = $checkout->move_country_field($fields);
        $fields = $checkout->update_company_fields($fields);

        $billing = $fields['billing'];
        $p = static function (string $key) use ($billing) {
            return $billing[$key]['priority'];
        };

        // Country lands right after last name, before company — checked
        // against BOTH the native (possibly-hidden) billing_company field
        // and the visible billing_company_display field, not just one:
        // the two are set independently (update_company_fields() derives
        // company_display's priority from billing_company's, but nothing
        // enforces they stay linked at every call site), so a regression
        // that only re-inverts one of them must still fail this test.
        TinyAssert::true($p('billing_last_name') < $p('billing_country'), 'country must be after last name');
        TinyAssert::true($p('billing_country') < $p('billing_company'), 'country must be before native billing_company');
        TinyAssert::true($p('billing_country') < $p('billing_company_display'), 'country must be before billing_company_display');

        // Every optional field sits after native phone/email, i.e. at the
        // very bottom, regardless of company's own priority.
        foreach (['invoice_email', 'purchase_order_number', 'project', 'department'] as $optional) {
            TinyAssert::true(
                $p('billing_email') < $p($optional),
                $optional . ' must sit after billing_email (native priority 110)'
            );
        }

        // And they preserve their own documented mutual order.
        TinyAssert::true($p('invoice_email') < $p('purchase_order_number'));
        TinyAssert::true($p('purchase_order_number') < $p('project'));
        TinyAssert::true($p('project') < $p('department'));
    }

    /**
     * TWO-25326. The ONE company-search control must
     * always be registered by update_company_fields() — the checkbox this
     * ticket is about ("Enable company search in address entry") only ever
     * decides WHERE it renders (address area vs payment tile, via
     * `company_search_location` — see derive_company_search_location() and
     * twoincDomHelper.syncCompanySearchTileLocation() in twoinc.js), never
     * whether it exists. A gate here that skips registration when the
     * checkbox is unchecked is exactly the bug TWO-25326 closes: the
     * payment-tile relocation JS then has nothing to move, and the buyer
     * sees no working search anywhere on the page. Checked in both
     * directions so a regression that reintroduces the gate in either
     * direction fails here rather than only live.
     */
    private static function testBillingCompanyDisplayAlwaysRegisteredRegardlessOfCheckbox(): void
    {
        foreach (['yes', 'no', null, ''] as $enableCompanySearch) {
            $gateway = new class ($enableCompanySearch) extends WC_Twoinc {
                private $enable_company_search;

                public function __construct($enable_company_search)
                {
                    $this->id = WC_Twoinc_Brand::get('gateway_id');
                    $this->enable_company_search = $enable_company_search;
                }

                public function get_option($key, $empty_value = null)
                {
                    return '';
                }

                public function get_enable_company_search()
                {
                    return $this->enable_company_search;
                }
            };

            $checkout = new WC_Twoinc_Checkout($gateway);
            $fields = $checkout->update_company_fields(['billing' => []]);

            TinyAssert::true(
                isset($fields['billing']['billing_company_display']),
                'billing_company_display must be registered when get_enable_company_search() returns ' . var_export($enableCompanySearch, true)
            );

            // The capture popover anchors to a text input; a <select> here
            // gives it nothing to attach to and no value to paint into.
            TinyAssert::same('text', $fields['billing']['billing_company_display']['type']);
            TinyAssert::same(false, isset($fields['billing']['billing_company_display']['options']));
        }
    }

    /**
     * woocommerce-plugin PR #486. WooCommerce core DELETES its own company field
     * — `unset($fields['company'])` in
     * WC_Countries::get_default_address_fields() — when
     * `woocommerce_checkout_company_field` reads 'hidden', which is also that
     * option's default on any store whose default checkout is the block
     * checkout. `#billing_company_field` was then absent from the rendered DOM
     * entirely (live-confirmed on staging), and it is one of the two
     * company-NAME surfaces toggleBusinessFields() chooses between, the field
     * WooCommerce POSTs the captured name in, and where the "search for
     * company" affordance is appended. Registering it here puts it beyond that
     * store-level toggle, exactly as billing_company_display/company_id
     * already are.
     *
     * `['billing' => []]` is precisely the shape the filter chain hands over
     * on such a store, so this is the real case, not a synthetic one.
     */
    private static function testNativeBillingCompanyRegisteredWhenCoreDropsIt(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
                $this->enabled = 'yes';
            }

            public function get_option($key, $empty_value = null)
            {
                return '';
            }
        };

        // Production filter order: move_country_field at priority 20, then
        // update_company_fields at 23. That order is load-bearing here —
        // move_country_field runs while billing_company is still absent and has
        // only its own `?? 30` fallback to position country against, and this
        // registration has to land at the priority that fallback assumed.
        $checkout = new WC_Twoinc_Checkout($gateway);
        $fields = $checkout->move_country_field(['billing' => []]);
        $fields = $checkout->update_company_fields($fields);

        TinyAssert::true(
            isset($fields['billing']['billing_company']),
            'billing_company must be registered even when core dropped it'
        );
        // Optional server-side: required-ness is decided client-side per
        // capture mode and per payment method (toggleBusinessFields'
        // requiredTargets). A server-side `required` would make every non-Two
        // checkout unsubmittable without a company name.
        TinyAssert::true(
            $fields['billing']['billing_company']['required'] === false,
            'billing_company must not be server-side required'
        );
        // NOT pre-hidden, unlike billing_company_display and company_id: this
        // is the surface a manual-entry buyer sees, and it must be on screen
        // before this plugin's JS has run at all.
        TinyAssert::true(
            !in_array('hidden', $fields['billing']['billing_company']['class'], true),
            'billing_company must not start hidden'
        );
        // Country still lands above it, which is what move_country_field's
        // own `?? 30` fallback and this registration's shared
        // $company_name_priority are for.
        TinyAssert::true(
            $fields['billing']['billing_country']['priority'] < $fields['billing']['billing_company']['priority'],
            'country must still sit above the force-registered billing_company'
        );
    }

    /**
     * The other half of the same change: a floor, never an override. A store
     * that does render the field — or a brand overlay that adjusts its label,
     * required-ness or priority — owns its own definition, and this plugin
     * must not flatten it back to the default shape.
     */
    private static function testNativeBillingCompanyNeverOverwritten(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_option($key, $empty_value = null)
            {
                return '';
            }
        };

        $existing = [
            'label' => 'Organisation',
            'required' => true,
            'class' => ['form-row-wide', 'brand-company'],
            'priority' => 45,
        ];

        $fields = (new WC_Twoinc_Checkout($gateway))->update_company_fields([
            'billing' => ['billing_company' => $existing],
        ]);

        TinyAssert::true(
            $fields['billing']['billing_company'] === $existing,
            'an existing billing_company definition must survive untouched'
        );
    }

    /**
     * If a future brand overlay ever pushes billing_company's own
     * priority unusually high, company/company_id/ country must not
     * invert above the fixed optional-fields baseline (200). Both
     * move_country_field() and update_company_fields() clamp their read
     * of company's priority at 190 to guarantee this.
     */
    private static function testCompanyPriorityClampPreventsInversionAboveOptionals(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_option($key, $empty_value = null)
            {
                return $key === 'add_field_invoice_email' ? 'yes' : '';
            }

            public function get_enable_company_search()
            {
                return 'yes';
            }
        };

        $checkout = new WC_Twoinc_Checkout($gateway);

        // A brand overlay pushing billing_company's priority far above the
        // optional baseline must still be clamped safe.
        $fields = ['billing' => ['billing_company' => ['priority' => 1000]]];

        $fields = $checkout->move_country_field($fields);
        $fields = $checkout->update_company_fields($fields);

        $billing = $fields['billing'];

        TinyAssert::true($billing['billing_country']['priority'] < 200, 'country must stay below the optional baseline');
        TinyAssert::true($billing['billing_company_display']['priority'] < 200, 'company must stay below the optional baseline');
        TinyAssert::true($billing['company_id']['priority'] < 200, 'company_id must stay below the optional baseline');
        TinyAssert::true($billing['company_id']['priority'] < $billing['invoice_email']['priority'], 'company_id must sort before the optional fields');
    }

    /**
     * WooCommerce's own
     * address-i18n.js re-derives #billing_country_field's client-side
     * priority from WC_Countries::get_country_locale()'s 'default' entry on
     * EVERY checkout load (not only when the buyer changes country), then
     * physically re-sorts the billing form's DOM by that priority —
     * entirely independent of the woocommerce_checkout_fields chain that
     * move_country_field()/update_company_fields() hook into. Confirmed
     * live against the real woocom-dev.staging.two.inc pod: server-rendered
     * HTML had country correctly above company, but the browser's own JS
     * silently re-inverted them a few hundred ms after load, using the
     * hardcoded core defaults (company priority 30, country priority 40)
     * from that locale array — values this plugin never touched before.
     * This never reproduced against a local fixture because it depends on
     * WooCommerce's bundled JS reading server-localized JSON, not on
     * anything this plugin's own tests exercised.
     *
     * sync_locale_country_priority() closes that second, independent path.
     */
    private static function testLocaleDefaultCountryPriorityStaysBelowCompany(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }
        };

        $checkout = new WC_Twoinc_Checkout($gateway);

        // Shape mirrors WC_Countries::get_default_address_fields(): bare
        // keys ('company', 'country'), not the 'billing_'-prefixed shape
        // move_country_field()/update_company_fields() operate on.
        $locale_default = [
            'company' => ['priority' => 30],
            'country' => ['priority' => 40],
        ];

        $fixed = $checkout->sync_locale_country_priority($locale_default);

        TinyAssert::true(
            $fixed['country']['priority'] < $fixed['company']['priority'],
            'locale-default country priority must stay below company, or address-i18n.js re-inverts them client-side'
        );

        // Same clamp ceiling as the server-side fix: an unusually high
        // company priority must not push country's derived value out of
        // its intended band either.
        $clamped = $checkout->sync_locale_country_priority(['company' => ['priority' => 1000]]);
        TinyAssert::true($clamped['country']['priority'] < 200, 'locale-default country priority must stay below the optional baseline even if company priority is huge');

        // If 'country' is ever absent from the locale-default array, this
        // must be a no-op, not an auto-vivified ['priority' => X] entry
        // with no type/label/class that would then be treated as the
        // field's real definition downstream.
        $no_country = $checkout->sync_locale_country_priority(['company' => ['priority' => 30]]);
        TinyAssert::true(!isset($no_country['country']), 'must not fabricate a country entry when WC did not provide one');
    }

    private static function testBuyerCompanyNameComesFromTheCapture(): void
    {
        $captured = new StubOrder();
        $captured->meta['company_name'] = 'Captured Buyer AS';

        $cases = [
            [$captured, 'Captured Buyer AS', 'the capture wins over the billing address line'],
            [new StubOrder(), 'Test Buyer AS', 'no capture recorded falls back to the address line']
        ];

        foreach ($cases as [$order, $expected, $description]) {
            $body = WC_Twoinc_Helper::compose_twoinc_order(
                $order,
                'test-order-reference',
                '912345678',
                'IT',
                'Project X',
                '',
                []
            );
            TinyAssert::same($expected, $body['buyer']['company']['company_name'], $description);
            // The address's own organisation name is never the capture's.
            TinyAssert::same('Test Buyer AS', $body['billing_address']['organization_name'], $description);
        }
    }

    private static function testConfirmationUrlHookReceivesUrlAndOrderId(): void
    {
        $captured = [];
        add_filter('twoinc_confirmation_url', static function ($url, $order_id) use (&$captured) {
            $captured = [$url, $order_id];
            return 'https://shop.example/example-overlay-gateway/confirm?order_id=' . $order_id;
        }, 10, 2);

        $body = self::composeOrder();

        TinyAssert::same(
            'https://shop.example/example-overlay-gateway/confirm?order_id=42',
            $body['merchant_urls']['merchant_confirmation_url']
        );
        TinyAssert::true(strpos($captured[0], '/twoinc-payment-gateway/confirm?order_id=42') !== false, 'Filter must receive the default URL: ' . $captured[0]);
        TinyAssert::same(42, $captured[1]);
    }

    private static function testOrderPayloadHookAugmentsBody(): void
    {
        add_filter('twoinc_order_payload', static function ($payload, $order) {
            $payload['vendor_name'] = 'Overlay Vendor';
            $payload['__order_is_object'] = is_object($order);
            return $payload;
        }, 10, 2);

        $body = self::composeOrder();

        TinyAssert::same('Overlay Vendor', $body['vendor_name']);
        TinyAssert::same(true, $body['__order_is_object']);
        // Base composition is untouched around the augmentation
        TinyAssert::same('NOK', $body['currency']);
        TinyAssert::same('42', $body['merchant_order_id']);
    }

    private static function testPaymentTermsLineHookAdjustsLineItems(): void
    {
        add_filter('twoinc_payment_terms_line', static function ($line_items, $payload) {
            $line_items[] = [
                'name' => 'Surcharge for ' . $payload['currency'],
                'type' => 'SERVICE',
            ];
            return $line_items;
        }, 10, 2);

        $body = self::composeOrder();

        TinyAssert::same(1, count($body['line_items']));
        TinyAssert::same('Surcharge for NOK', $body['line_items'][0]['name']);
    }

    private static function testFeeLineItemNameUsesResolvedLabelWithoutPrefix(): void
    {
        // TWO-25046: the API line-item name for a cart fee must be the
        // fee's own (already resolved, translated, brand-correct) name —
        // no hardcoded 'Fee - ' prefix. Magento's ComposeOrder is the
        // reference: it never prefixes the surcharge description.
        $fee = new class {
            public function get_name()
            {
                return 'Servicekosten';
            }

            public function get_total()
            {
                return 10.0;
            }

            public function get_total_tax()
            {
                return 2.5;
            }

            public function get_taxes()
            {
                return ['total' => []];
            }
        };

        $items = WC_Twoinc_Helper::get_line_items([], [], [$fee], new StubOrder());

        TinyAssert::same(1, count($items));
        TinyAssert::same('Servicekosten', $items[0]['name']);
        TinyAssert::same('SERVICE', $items[0]['type']);
        TinyAssert::true(
            strpos($items[0]['name'], 'Fee - ') === false,
            'Fee line-item name must not carry a hardcoded prefix'
        );
    }

    private static function testEditOrderAppliesSameBrandHooks(): void
    {
        // Create/edit symmetry: a brand line item or payload mutation applied
        // at creation must survive the edit PUT body too.
        add_filter('twoinc_payment_terms_line', static function ($line_items, $payload) {
            $line_items[] = ['name' => 'Brand line', 'type' => 'SERVICE'];
            return $line_items;
        }, 10, 2);
        add_filter('twoinc_order_payload', static function ($payload, $order) {
            $payload['vendor_name'] = 'Overlay Vendor';
            return $payload;
        }, 10, 2);

        $body = WC_Twoinc_Helper::compose_twoinc_edit_order(new StubOrder(), 'IT', 'Project X', '');

        TinyAssert::same('Brand line', $body['line_items'][0]['name']);
        TinyAssert::same('Overlay Vendor', $body['vendor_name']);
    }

    private static function testShippingDetailsOmitTrackingWithoutMeta(): void
    {
        $body = self::composeOrder();

        TinyAssert::true(isset($body['shipping_details']['expected_delivery_date']));
        TinyAssert::same(false, array_key_exists('tracking_number', $body['shipping_details']));
        TinyAssert::same(false, array_key_exists('carrier_name', $body['shipping_details']));
        TinyAssert::same(false, array_key_exists('carrier_tracking_url', $body['shipping_details']));
    }

    private static function testShippingDetailsFromShipmentTrackingMeta(): void
    {
        // Predefined-carrier entry: provider slug becomes carrier_name and
        // no tracking URL is sent (it lives in the tracking plugin's
        // carrier list, not in meta). The LATEST entry must win.
        $order = new StubOrder();
        $order->meta['_wc_shipment_tracking_items'] = [
            ['tracking_provider' => 'dhl', 'tracking_number' => 'OLD-1'],
            ['tracking_provider' => 'postnord-se', 'tracking_number' => 'PN123456789SE'],
        ];

        $details = WC_Twoinc_Helper::get_shipping_details($order);

        TinyAssert::same('PN123456789SE', $details['tracking_number']);
        TinyAssert::same('postnord-se', $details['carrier_name']);
        TinyAssert::same(false, array_key_exists('carrier_tracking_url', $details));

        // Custom-carrier entry: free-text provider name wins over the slug
        // and its link is forwarded.
        $order->meta['_wc_shipment_tracking_items'] = [
            [
                'tracking_provider' => '',
                'custom_tracking_provider' => 'Nordic Couriers',
                'custom_tracking_link' => 'https://track.example/PN1',
                'tracking_number' => 'NC-42',
            ],
        ];

        $details = WC_Twoinc_Helper::get_shipping_details($order);

        TinyAssert::same('NC-42', $details['tracking_number']);
        TinyAssert::same('Nordic Couriers', $details['carrier_name']);
        TinyAssert::same('https://track.example/PN1', $details['carrier_tracking_url']);

        // Malformed entries (no tracking_number, or non-array) must not
        // emit partial tracking fields.
        $order->meta['_wc_shipment_tracking_items'] = [
            ['tracking_provider' => 'dhl', 'tracking_number' => ''],
        ];
        $details = WC_Twoinc_Helper::get_shipping_details($order);
        TinyAssert::same(false, array_key_exists('tracking_number', $details));
        TinyAssert::same(false, array_key_exists('carrier_name', $details));

        $order->meta['_wc_shipment_tracking_items'] = ['not-an-entry'];
        $details = WC_Twoinc_Helper::get_shipping_details($order);
        TinyAssert::same(false, array_key_exists('tracking_number', $details));

        // The meta key is world-writable: numeric values are normalised to
        // strings, whitespace-only and non-scalar values are dropped, and
        // a tracking number with no provider fields emits no carrier_name.
        $order->meta['_wc_shipment_tracking_items'] = [
            ['tracking_provider' => 'dhl', 'tracking_number' => 12345],
        ];
        $details = WC_Twoinc_Helper::get_shipping_details($order);
        TinyAssert::same('12345', $details['tracking_number']);

        $order->meta['_wc_shipment_tracking_items'] = [
            ['tracking_number' => 'LONESOME-1'],
        ];
        $details = WC_Twoinc_Helper::get_shipping_details($order);
        TinyAssert::same('LONESOME-1', $details['tracking_number']);
        TinyAssert::same(false, array_key_exists('carrier_name', $details));

        $order->meta['_wc_shipment_tracking_items'] = [
            ['tracking_provider' => 'dhl', 'tracking_number' => '   '],
        ];
        $details = WC_Twoinc_Helper::get_shipping_details($order);
        TinyAssert::same(false, array_key_exists('tracking_number', $details));

        $order->meta['_wc_shipment_tracking_items'] = [
            ['tracking_provider' => ['nested'], 'tracking_number' => ['nested']],
        ];
        $details = WC_Twoinc_Helper::get_shipping_details($order);
        TinyAssert::same(false, array_key_exists('tracking_number', $details));
        TinyAssert::same(false, array_key_exists('carrier_name', $details));

        // Booleans are dropped, not coerced (strval(true) would emit '1').
        $order->meta['_wc_shipment_tracking_items'] = [
            ['tracking_provider' => 'dhl', 'tracking_number' => true],
        ];
        $details = WC_Twoinc_Helper::get_shipping_details($order);
        TinyAssert::same(false, array_key_exists('tracking_number', $details));
    }

    private static function testProcessUpdateRefusesTerminalStates(): void
    {
        // The Two API rejects order edits once fulfilment has started;
        // without this gate a post-completion change (tracking number
        // added late) would fire a guaranteed-rejected edit on every
        // admin save. No-HTTP is asserted structurally: composing and
        // sending would fatal on StubOrder methods that don't exist.
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
            }
        };
        $method = new ReflectionMethod(WC_Twoinc::class, 'process_update_twoinc_order');
        $method->setAccessible(true);

        $twoinc_meta = [
            'order_reference' => 'test-order-reference',
            'company_id' => '912345678',
            'department' => '',
            'project' => '',
            'purchase_order_number' => '',
            'invoice_emails' => [],
            'payment_reference_message' => '',
            'payment_reference_ocr' => '',
            'payment_reference' => '',
            'payment_reference_type' => '',
            'vendor_name' => '',
        ];

        foreach (["FULFILLING", "FULFILLED", "DELIVERED", "CANCELLED", "REFUNDED", "PARTIALLY_REFUNDED"] as $state) {
            $order = new StubOrder();
            $order->meta[WC_Twoinc_Brand::meta_key('order_state')] = $state;
            TinyAssert::same(false, $method->invoke($gateway, $order, $twoinc_meta), "state $state must refuse the edit");
        }

        // Editable state whose body hash is already current: in sync,
        // returns true, still without composing an HTTP request.
        $order = new StubOrder();
        $order->meta[WC_Twoinc_Brand::meta_key('order_state')] = 'CONFIRMED';
        $order->meta[WC_Twoinc_Brand::meta_key('req_body_hash')] = WC_Twoinc_Helper::hash_order($order, $twoinc_meta);
        TinyAssert::same(true, $method->invoke($gateway, $order, $twoinc_meta));
    }

    /** TWO-26171: a refused admin edit marks the order once; tracking, an unchanged save and later saves do not. */
    private static function testRefusedEditMarksTheOrderOnce(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
            }
        };
        $method = new ReflectionMethod(WC_Twoinc::class, 'process_update_twoinc_order');
        $method->setAccessible(true);
        $twoinc_meta = [
            'order_reference' => 'test-order-reference', 'company_id' => '912345678', 'department' => '', 'project' => '',
            'purchase_order_number' => '', 'invoice_emails' => [], 'payment_reference_message' => '', 'payment_reference_ocr' => '',
            'payment_reference' => '', 'payment_reference_type' => '', 'vendor_name' => '',
        ];
        $hash_key = WC_Twoinc_Brand::meta_key('invoice_hash');
        $marker_key = WC_Twoinc_Brand::meta_key('not_sent_at');
        $new_order = function (float $total) {
            return new class ($total) extends StubOrder {
                private $total;

                public function __construct(float $total)
                {
                    $this->total = $total;
                }

                public function get_total()
                {
                    return $this->total;
                }
            };
        };
        $tracking = [['tracking_provider' => 'dhl', 'tracking_number' => 'LATE-1']];

        // [accepted total, total now, tracking added, already marked, baseline stored, trigger, notes, marked, baseline after, description]
        $cases = [
            [125.0, 125.0, false, false, true, 'admin_edit', 0, false, true, 'unchanged save'],
            [125.0, 125.0, true, false, true, 'admin_edit', 0, false, true, 'tracking number added after fulfilment'],
            [125.0, 150.0, false, false, true, 'admin_edit', 1, true, true, 'amount edited after fulfilment'],
            [125.0, 150.0, false, true, true, 'admin_edit', 0, true, true, 'second refused save'],
            [125.0, 150.0, false, false, false, 'admin_edit', 0, false, true, 'order from before the invoice hash takes a baseline'],
            [125.0, 150.0, false, false, true, 'tracking_number', 0, false, true, 'tracking push is not an admin edit'],
        ];
        foreach ($cases as [$accepted, $now, $add_tracking, $marked, $baseline, $trigger, $notes, $marked_after, $baseline_after, $desc]) {
            $order = $new_order($now);
            $order->meta[WC_Twoinc_Brand::meta_key('order_state')] = 'FULFILLED';
            if ($baseline) {
                $order->meta[$hash_key] = WC_Twoinc_Helper::hash_order_pair($new_order($accepted), $twoinc_meta)[1];
            }
            if ($marked) {
                $order->meta[$marker_key] = '2026-10-01 09:00';
            }
            if ($add_tracking) {
                $order->meta['_wc_shipment_tracking_items'] = $tracking;
            }
            TinyAssert::same(false, $method->invoke($gateway, $order, $twoinc_meta, false, $trigger), "$desc: refused");
            TinyAssert::same($notes, count($order->notes), "$desc: notes");
            TinyAssert::same($marked_after, ($order->meta[$marker_key] ?? '') !== '', "$desc: marker");
            TinyAssert::same($baseline_after, ($order->meta[$hash_key] ?? '') !== '', "$desc: baseline");
        }

        // The marker is shown on the order page.
        $order = $new_order(125.0);
        $order->payment_method = WC_Twoinc_Brand::get('gateway_id');
        $order->meta[$marker_key] = '2026-10-01 09:00';
        ob_start();
        $gateway->add_invoice_credit_note_urls($order);
        $html = ob_get_clean();
        TinyAssert::true(strpos($html, 'since 2026-10-01 09:00 UTC were not sent to') !== false, 'marker shown: ' . $html);
    }

    /**
     * TWO-27376: the cancel URL carries a nonce for whoever builds the body, so the checkout and an admin save
     * build different URLs for the same order. Neither hash moves with them; a real edit still moves the change hash.
     */
    private static function testTheChangeHashIgnoresTheMerchantUrls(): void
    {
        $twoinc_meta = [
            'order_reference' => 'test-order-reference', 'company_id' => '912345678', 'department' => '', 'project' => '',
            'purchase_order_number' => '', 'invoice_emails' => [], 'payment_reference_message' => '', 'payment_reference_ocr' => '',
            'payment_reference' => '', 'payment_reference_type' => '', 'vendor_name' => '',
        ];
        $order_at = function (string $cancel_url, string $edit_url) {
            return new class ($cancel_url, $edit_url) extends StubOrder {
                private $urls;

                public function __construct(string $cancel_url, string $edit_url)
                {
                    $this->urls = [$cancel_url, $edit_url];
                }

                public function get_cancel_order_url()
                {
                    return $this->urls[0];
                }

                public function get_edit_order_url()
                {
                    return $this->urls[1];
                }
            };
        };
        $base = WC_Twoinc_Helper::hash_order_pair($order_at('https://shop.example/cancel?_wpnonce=aaa111', 'https://shop.example/edit'), $twoinc_meta);
        $cases = [
            // cancel URL, edit URL, description
            ['https://shop.example/cancel?_wpnonce=bbb222', 'https://shop.example/edit', 'another nonce on the cancel URL'],
            ['https://shop.example/cancel?_wpnonce=aaa111&amp;x=1', 'https://shop.example/edit', 'a cancel URL with other parameters'],
            ['https://shop.example/cancel?_wpnonce=aaa111', 'https://shop.example/edit?post=2', 'another edit URL'],
        ];
        foreach ($cases as [$cancel_url, $edit_url, $description]) {
            TinyAssert::same($base, WC_Twoinc_Helper::hash_order_pair($order_at($cancel_url, $edit_url), $twoinc_meta), $description);
        }
        $twoinc_meta['purchase_order_number'] = 'PO-2';
        TinyAssert::true(
            WC_Twoinc_Helper::hash_order_pair($order_at('https://shop.example/cancel?_wpnonce=aaa111', 'https://shop.example/edit'), $twoinc_meta)[0] !== $base[0],
            'a real edit still moves the change hash'
        );
    }

    /**
     * TWO-27374: the Checkout block stores address text through wp_kses, which writes "&" as "&amp;", and the
     * order screen saves it back as "&". Both are the same order to Two: no hash moves, and Two is sent "&".
     */
    private static function testHtmlEncodedAddressTextIsTheSameOrder(): void
    {
        $twoinc_meta = [
            'order_reference' => 'test-order-reference', 'company_id' => '912345678', 'department' => '', 'project' => '',
            'purchase_order_number' => '', 'invoice_emails' => [], 'payment_reference_message' => '', 'payment_reference_ocr' => '',
            'payment_reference' => '', 'payment_reference_type' => '', 'vendor_name' => '',
        ];
        $order_with = function (string $field, string $value) {
            return new class ($field, $value) extends StubOrder {
                private $fields;

                public function __construct(string $field, string $value)
                {
                    $this->fields = [$field => $value, 'shipping_city' => 'Oslo', 'shipping_country' => 'NO'];
                }

                private function field(string $name, string $default): string
                {
                    return $this->fields[$name] ?? $default;
                }

                public function get_billing_company()
                {
                    return $this->field('billing_company', parent::get_billing_company());
                }

                public function get_billing_address_1()
                {
                    return $this->field('billing_address_1', parent::get_billing_address_1());
                }

                public function get_billing_address_2()
                {
                    return $this->field('billing_address_2', parent::get_billing_address_2());
                }

                public function get_billing_city()
                {
                    return $this->field('billing_city', parent::get_billing_city());
                }

                public function get_billing_first_name()
                {
                    return $this->field('billing_first_name', parent::get_billing_first_name());
                }

                public function get_shipping_company()
                {
                    return $this->field('shipping_company', parent::get_shipping_company());
                }

                public function get_shipping_city()
                {
                    return $this->field('shipping_city', parent::get_shipping_city());
                }

                public function get_shipping_country()
                {
                    return $this->field('shipping_country', parent::get_shipping_country());
                }
            };
        };

        // [field, as the Checkout block stores it, as the order screen saves it, description]
        $cases = [
            ['billing_company', 'Smith &amp; Sons Ltd', 'Smith & Sons Ltd', 'billing company'],
            ['billing_address_1', '1 High &amp; Low Street', '1 High & Low Street', 'street'],
            ['billing_address_2', 'Unit 3 &amp; 4', 'Unit 3 & 4', 'second address line'],
            ['billing_city', 'Hill &amp; Dale', 'Hill & Dale', 'city'],
            ['billing_first_name', 'Jan &amp; Piet', 'Jan & Piet', 'buyer first name'],
            ['shipping_company', 'Brown &amp; Co', 'Brown & Co', 'delivery company'],
            ['billing_company', 'Quote &#039;n&#039; Co', "Quote 'n' Co", 'an encoded apostrophe'],
        ];
        foreach ($cases as [$field, $stored, $saved, $desc]) {
            $placed = $order_with($field, $stored);
            $resaved = $order_with($field, $saved);
            [$change, $invoice] = WC_Twoinc_Helper::hash_order_pair($placed, $twoinc_meta);
            TinyAssert::same([$change, $invoice], WC_Twoinc_Helper::hash_order_pair($resaved, $twoinc_meta), "$desc: both hashes unchanged by the screen's save");
            $create = json_encode(WC_Twoinc_Helper::compose_twoinc_order($placed, 'test-order-reference', '912345678', '', '', '', []), JSON_UNESCAPED_UNICODE);
            $edit = json_encode(WC_Twoinc_Helper::compose_twoinc_edit_order($placed, '', '', ''), JSON_UNESCAPED_UNICODE);
            // The edit body carries no buyer name.
            $bodies = ['create' => $create] + ($field === 'billing_first_name' ? [] : ['edit' => $edit]);
            foreach ($bodies as $body => $json) {
                TinyAssert::true(strpos($json, $saved) !== false && strpos($json, $stored) === false, "$desc: the $body body carries the plain text");
            }
        }

        // Line names round-trip the same way: a shipping method title saved in the settings is stored encoded, and
        // the order screen's items save writes each line's name back as the screen showed it.
        $product = function (string $name) {
            return [[new StubProductLineItem(['name' => $name, 'line_subtotal' => 10.0, 'line_total' => 10.0])], [], []];
        };
        // A line whose product still exists: its name is the catalogue's.
        $live_product = function (string $name) {
            $product = new class ($name) {
                private $name;

                public function __construct(string $name)
                {
                    $this->name = $name;
                }

                public function get_name()
                {
                    return $this->name;
                }

                public function get_description()
                {
                    return '';
                }

                public function get_id()
                {
                    return 0;
                }

                public function get_permalink()
                {
                    return '';
                }

                public function get_sku()
                {
                    return '';
                }
            };
            return [[new StubProductLineItem(['name' => 'Order line', 'line_subtotal' => 10.0, 'line_total' => 10.0, 'data' => $product])], [], []];
        };
        $shipping = function (string $name) {
            return [[], [new class ($name) extends StubShippingItem {
                private $label;

                public function __construct(string $label)
                {
                    parent::__construct(5.0, 0.0);
                    $this->label = $label;
                }

                public function get_name()
                {
                    return $this->label;
                }
            }], []];
        };
        $fee = function (string $name) {
            return [[], [], [new class ($name) {
                private $label;

                public function __construct(string $label)
                {
                    $this->label = $label;
                }

                public function get_name()
                {
                    return $this->label;
                }

                public function get_total()
                {
                    return 2.0;
                }

                public function get_total_tax()
                {
                    return 0.0;
                }

                public function get_taxes()
                {
                    return ['total' => []];
                }
            }]];
        };
        // [line builder, as stored, as the order screen saves it, the name Two is sent, description]
        $line_cases = [
            [$product, 'Nuts &amp; Bolts', 'Nuts & Bolts', 'Nuts & Bolts', 'line of a deleted product'],
            [$live_product, 'Nuts &amp; Bolts', 'Nuts & Bolts', 'Nuts & Bolts', 'line of a live product'],
            [$shipping, 'Click &amp; Collect', 'Click & Collect', 'Shipping - Click & Collect', 'shipping line'],
            [$fee, 'Handling &amp; Packing', 'Handling & Packing', 'Handling & Packing', 'fee line'],
        ];
        foreach ($line_cases as [$lines, $stored, $saved, $sent, $desc]) {
            $names = [];
            foreach ([$stored, $saved] as $name) {
                [$products, $shippings, $fees] = $lines($name);
                $names[] = WC_Twoinc_Helper::get_line_items($products, $shippings, $fees, new StubOrder())[0]['name'];
            }
            TinyAssert::same([$sent, $sent], $names, "$desc: sent as plain text, stored or saved");
        }
    }

    /**
     * TWO-27374: one order-screen Update that edits what the invoice bills and sets the fulfilment status sends
     * the edit before the fulfilment, so the save that follows has nothing to refuse. An unchanged order is
     * fulfilled without an edit round-trip.
     */
    private static function testCompletionSendsAPendingInvoiceEditFirst(): void
    {
        $twoinc_meta = [
            'order_reference' => 'test-order-reference', 'company_id' => '912345678', 'department' => '', 'project' => '',
            'purchase_order_number' => '', 'invoice_emails' => [], 'payment_reference_message' => '', 'payment_reference_ocr' => '',
            'payment_reference' => '', 'payment_reference_type' => '', 'vendor_name' => 'Vendor',
        ];
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
            }

            public function get_option($key, $empty_value = null)
            {
                return $key === 'api_key' ? 'key' : ($empty_value ?? '');
            }

            public function get_merchant_id()
            {
                return '42';
            }

            /** @var bool Two refuses the edit. */
            public $refuse_edit = false;

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = array(), $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                if ($this->refuse_edit && $method === 'PUT') {
                    $GLOBALS['__twoinc_test_http_calls'][] = ['url' => $endpoint, 'args' => ['method' => $method]];
                    return ['response' => ['code' => 400], 'body' => json_encode(['error_message' => 'Refused']), 'headers' => []];
                }
                return parent::make_request($endpoint, $payload, $method, $params, $api_key_override, $timeout, $idempotency_key);
            }
        };
        $process_update = new ReflectionMethod(WC_Twoinc::class, 'process_update_twoinc_order');
        $process_update->setAccessible(true);
        // An order of one product line and one shipping line; the product's name is the catalogue's.
        $new_order = function (array $lines) {
            [$total, $product_name, $shipping_name, $product_id] = $lines + [3 => 501];
            return new class ($total, $product_name, $shipping_name, $product_id) extends StubOrder {
                private $total;
                private $lines;

                public function __construct(float $total, string $product_name, string $shipping_name, int $product_id)
                {
                    $this->total = $total;
                    $product = new class ($product_name) {
                        private $name;

                        public function __construct(string $name)
                        {
                            $this->name = $name;
                        }

                        public function get_name()
                        {
                            return $this->name;
                        }

                        public function get_description()
                        {
                            return '';
                        }

                        public function get_id()
                        {
                            return 0;
                        }

                        public function get_permalink()
                        {
                            return '';
                        }

                        public function get_sku()
                        {
                            return '';
                        }
                    };
                    $net = $total - 25.0;
                    $this->lines = [
                        'line_item' => [new StubProductLineItem(['name' => 'Order line', 'line_subtotal' => $net, 'line_total' => $net, 'data' => $product, 'product_id' => $product_id])],
                        'shipping' => [new class ($shipping_name) extends StubShippingItem {
                            private $label;

                            public function __construct(string $label)
                            {
                                parent::__construct(25.0, 0.0);
                                $this->label = $label;
                            }

                            public function get_name()
                            {
                                return $this->label;
                            }
                        }],
                    ];
                }

                public function get_total()
                {
                    return $this->total;
                }

                public function get_items($type = 'line_item')
                {
                    return $this->lines[$type] ?? [];
                }
            };
        };
        $meta_for = function (array $accepted, string $state, bool $company_id) use ($new_order, $twoinc_meta) {
            [$change, $invoice] = WC_Twoinc_Helper::hash_order_pair($new_order($accepted), $twoinc_meta);
            return [
                WC_Twoinc_Brand::prefixed_name('order_id') => 'two-order-1',
                WC_Twoinc_Brand::meta_key('merchant_id') => '42',
                WC_Twoinc_Brand::meta_key('order_state') => $state,
                WC_Twoinc_Brand::meta_key('order_reference') => 'test-order-reference',
                WC_Twoinc_Brand::meta_key('req_body_hash') => $change,
                WC_Twoinc_Brand::meta_key('invoice_hash') => $invoice,
                'vendor_name' => 'Vendor',
            ] + ($company_id ? ['company_id' => '912345678'] : []);
        };

        $put = 'PUT /v1/order/two-order-1';
        $fulfil = 'POST /v1/order/two-order-1/fulfillments';
        $placed = [125.0, 'Widget', 'Courier'];
        $repriced = [150.0, 'Widget', 'Courier'];
        // [as Two accepted it, as it is now, tracking added, Two refuses the edit, from the order screen,
        //  company number on the order, requests sent, refused-edit marker, description]
        $cases = [
            [$placed, $placed, false, false, true, true, [$fulfil], false, 'unchanged order: fulfilled with no edit'],
            [$placed, $repriced, false, false, true, true, [$put, $fulfil], false, 'amount edited in the same Update: edit sent first'],
            [$placed, $placed, true, false, true, true, [$put, $fulfil], false, 'tracking added: edit sent first'],
            [$placed, $repriced, false, true, true, true, [$put, $fulfil], true, 'edit refused: still fulfilled, and the edit is marked not sent'],
            [$placed, $placed, false, false, false, true, [$fulfil], false, 'status set in code, unchanged order: no edit'],
            [$placed, $repriced, false, false, false, true, [$put, $fulfil], false, 'status set in code after an edit: edit sent first'],
            [$placed, [125.0, 'Widget Pro', 'Courier'], false, false, false, true, [$fulfil], false, 'status set in code after a catalogue rename: no edit'],
            [$placed, [125.0, 'Widget', 'Courier Express'], false, false, false, true, [$put, $fulfil], false, 'status set in code after a shipping title change: edit sent first'],
            [$placed, [125.0, 'Gadget', 'Courier', 502], false, false, true, true, [$put, $fulfil], false, 'product swapped at the same quantity and price in the same Update: edit sent first'],
            [$placed, $repriced, false, false, false, false, [$fulfil], false, 'no company number on the order: the Two order is not read and no edit is sent'],
        ];
        foreach ($cases as [$accepted, $now, $tracking, $refuse, $from_screen, $company_id, $requests, $marked, $desc]) {
            $order = $new_order($now);
            $order->payment_method = WC_Twoinc_Brand::get('gateway_id');
            $order->meta = $meta_for($accepted, 'VERIFIED', $company_id);
            if ($tracking) {
                $order->meta['_wc_shipment_tracking_items'] = [['tracking_provider' => 'dhl', 'tracking_number' => 'TR-1']];
            }
            $GLOBALS['__twoinc_test_wc_orders'] = [42 => $order];
            $GLOBALS['__twoinc_test_http_calls'] = [];
            $gateway->refuse_edit = $refuse;
            self::withGatewayInstance($gateway, function () {
                // How WooCommerce reports every status change, from the order screen or from code.
                WC_Twoinc::on_order_status_changed(42, 'processing', 'completed');
            });
            if ($from_screen) {
                // The order screen's own sync, which runs after the status change.
                $process_update->invoke($gateway, $order, $twoinc_meta);
            }
            $sent = array_map(function ($call) {
                return ($call['args']['method'] ?? 'GET') . ' ' . parse_url($call['url'], PHP_URL_PATH);
            }, $GLOBALS['__twoinc_test_http_calls']);
            TinyAssert::same($requests, $sent, "$desc: requests");
            TinyAssert::same('FULFILLING', $order->meta[WC_Twoinc_Brand::meta_key('order_state')], "$desc: fulfilled");
            TinyAssert::same($marked, ($order->meta[WC_Twoinc_Brand::meta_key('not_sent_at')] ?? '') !== '', "$desc: refused-edit marker");
            TinyAssert::true(strpos(implode("\n", $order->notes), 'Unable to retrieve') === false, "$desc: no failed-read note");
        }
        $gateway->refuse_edit = false;

        // A fulfilled order saved on the order screen: only what the screen can edit counts as an edit.
        // [as it is now, refused-edit marker, description]
        $saved_cases = [
            [[125.0, 'Widget Pro', 'Courier'], false, 'product renamed in the catalogue: no edit'],
            [[125.0, 'Widget', 'Courier Express'], true, 'shipping title changed: an edit not sent'],
            [[125.0, 'Gadget', 'Courier', 502], true, 'product swapped at the same quantity and price: an edit not sent'],
        ];
        foreach ($saved_cases as [$now, $marked, $desc]) {
            $order = $new_order($now);
            $order->meta = $meta_for($placed, 'FULFILLED', true);
            $process_update->invoke($gateway, $order, $twoinc_meta);
            TinyAssert::same($marked, ($order->meta[WC_Twoinc_Brand::meta_key('not_sent_at')] ?? '') !== '', "$desc: refused-edit marker");
        }
        $GLOBALS['__twoinc_test_wc_orders'] = [];
        $GLOBALS['__twoinc_test_http_calls'] = [];
    }

    /** TWO-26205: WooCommerce is told the plugin supports HPOS and the checkout blocks. */
    private static function testDeclaresFeatureCompatibility(): void
    {
        $source = file_get_contents(__DIR__ . '/../../tillit-payment-gateway.php');
        $cases = [
            ["add_action('before_woocommerce_init', 'twoinc_declare_feature_compatibility');", 'declared before WooCommerce initialises'],
            ["declare_compatibility('custom_order_tables', __FILE__, true)", 'High-Performance Order Storage'],
            ["declare_compatibility('cart_checkout_blocks', __FILE__, true)", 'cart and checkout blocks'],
        ];
        foreach ($cases as [$needle, $desc]) {
            TinyAssert::true(strpos($source, $needle) !== false, $desc);
        }
    }

    /**
     * TWO-27181: WordPress drops a stylesheet whose dependency is not
     * registered, and logs it. The Checkout block stylesheet is enqueued only
     * right after the stylesheet it depends on, never from the Blocks
     * integration, which WooCommerce calls during init on every request.
     */
    private static function testBlocksStylesheetFollowsTheStylesheetItDependsOn(): void
    {
        $main = (string) file_get_contents(dirname(__DIR__, 2) . '/tillit-payment-gateway.php');
        $blocks = (string) file_get_contents(dirname(__DIR__, 2) . '/class/WC_Twoinc_Blocks_Support.php');
        preg_match('/function wc_twoinc_enqueue_styles\(\)\s*\{(.*?)\n\}/s', $main, $match);
        $body = $match[1] ?? '';
        $base = strpos($body, "wp_enqueue_style('twoinc-payment-gateway-css'");
        $skin = strpos($body, "'twoinc-blocks-checkout'");
        $cases = [
            [$base !== false, 'the storefront enqueues the base stylesheet'],
            [$base !== false && $skin !== false && $base < $skin, 'and the Checkout block stylesheet after it'],
            [preg_match("/'twoinc-blocks-checkout',[^;]*\\['twoinc-payment-gateway-css'\\]/s", $body) === 1, 'naming it as its dependency'],
            [strpos($blocks, 'wp_enqueue_style') === false, 'the Blocks integration enqueues no stylesheet'],
        ];
        foreach ($cases as [$holds, $description]) {
            TinyAssert::true($holds, $description);
        }
    }

    /** TWO-26175: the admin order-form save (legacy and HPOS screens) reaches the edit path for configured Two orders only. */
    private static function testAdminOrderSaveReachesTheEditPath(): void
    {
        $source = file_get_contents(__DIR__ . '/../../tillit-payment-gateway.php');
        TinyAssert::true(
            strpos($source, "add_action('woocommerce_process_shop_order_meta', 'WC_Twoinc::on_admin_order_save', 45, 1);") !== false,
            'registered at plugins_loaded, after WC_Meta_Box_Order_Data::save (priority 40)'
        );
        TinyAssert::true(
            strpos(file_get_contents(__DIR__ . '/../../class/WC_Twoinc.php'), "'wp_after_insert_post'") === false,
            'the post-screen-only hook is gone'
        );
        TinyAssert::true((new ReflectionMethod(WC_Twoinc::class, 'on_admin_order_save'))->isStatic(), 'static, so no gateway instance is needed to register it');

        $make_gateway = function (string $api_key) {
            return new class ($api_key) extends WC_Twoinc {
                private $api_key;

                public function __construct(string $api_key)
                {
                    $this->api_key = $api_key;
                }

                public function get_option($key, $empty_value = null)
                {
                    return $key === 'api_key' ? $this->api_key : ($empty_value ?? '');
                }

                public function get_merchant_id()
                {
                    return '42';
                }
            };
        };
        $marker_key = WC_Twoinc_Brand::meta_key('not_sent_at');

        $two = WC_Twoinc_Brand::get('gateway_id');
        // [payment method, order type, api key, order found, marked, description]
        $cases = [
            [$two, 'shop_order', 'key', true, true, 'a Two order edit is sent through the edit path'],
            ['bacs', 'shop_order', 'key', true, false, 'another gateway\'s order is left alone'],
            [$two, 'shop_subscription', 'key', true, false, 'another order type saved on its own screen is left alone'],
            [$two, 'shop_order', '', true, false, 'an unconfigured gateway sends nothing'],
            [$two, 'shop_order', 'key', false, false, 'an unknown order id is ignored'],
        ];
        foreach ($cases as [$payment_method, $type, $api_key, $found, $marked, $desc]) {
            // A fulfilled order whose invoice changed since Two last accepted it: reaching the
            // edit path as an admin edit is what sets the refused-edit marker (TWO-26171).
            $order = new StubOrder();
            $order->payment_method = $payment_method;
            $order->type = $type;
            $order->meta = [
                WC_Twoinc_Brand::prefixed_name('order_id') => 'two-order-1',
                WC_Twoinc_Brand::meta_key('merchant_id') => '42',
                WC_Twoinc_Brand::meta_key('order_state') => 'FULFILLED',
                WC_Twoinc_Brand::meta_key('invoice_hash') => 'hash-of-an-earlier-invoice',
                'vendor_name' => 'Vendor',
                'company_id' => '912345678',
            ];
            $GLOBALS['__twoinc_test_wc_orders'] = $found ? [42 => $order] : [];
            self::withGatewayInstance($make_gateway($api_key), function () {
                WC_Twoinc::on_admin_order_save(42);
            });
            TinyAssert::same($marked, ($order->meta[$marker_key] ?? '') !== '', "$desc: marker");
        }
        $GLOBALS['__twoinc_test_wc_orders'] = [];
    }

    private static function testShippingDetailsCarriedByCreateAndEditBodies(): void
    {
        $order = new StubOrder();
        $order->meta['_wc_shipment_tracking_items'] = [
            ['tracking_provider' => 'bring', 'tracking_number' => 'BR-7'],
        ];

        $create = WC_Twoinc_Helper::compose_twoinc_order(
            $order,
            'test-order-reference',
            '912345678',
            'IT',
            'Project X',
            '',
            []
        );
        $edit = WC_Twoinc_Helper::compose_twoinc_edit_order($order, 'IT', 'Project X', '');

        TinyAssert::same('BR-7', $create['shipping_details']['tracking_number']);
        TinyAssert::same('bring', $create['shipping_details']['carrier_name']);
        // Tracking fields only — expected_delivery_date is computed from
        // "now" per call and would flake across a midnight rollover.
        TinyAssert::same('BR-7', $edit['shipping_details']['tracking_number']);
        TinyAssert::same('bring', $edit['shipping_details']['carrier_name']);
    }

    private static function testShippingDetailsFilterOverrides(): void
    {
        // Merchant escape hatch (TWO-24762 option 2): tracking data living
        // outside the shipment-tracking meta convention can be injected.
        add_filter('twoinc_shipping_details', static function ($details, $order) {
            $details['tracking_number'] = 'FILTERED-1';
            $details['carrier_name'] = 'Filter Carrier';
            return $details;
        }, 10, 2);

        $body = self::composeOrder();

        TinyAssert::same('FILTERED-1', $body['shipping_details']['tracking_number']);
        TinyAssert::same('Filter Carrier', $body['shipping_details']['carrier_name']);
    }

    private static function testShippingDetailsFilterGarbageDiscarded(): void
    {
        // The filter fires at checkout order creation too — a broken
        // merchant callback returning a non-array must not be able to put
        // scalar garbage in the create body (that would break checkout,
        // not just tracking). The composed value wins instead.
        add_filter('twoinc_shipping_details', static function ($details, $order) {
            return null;
        }, 10, 2);

        $body = self::composeOrder();

        TinyAssert::true(is_array($body['shipping_details']));
        TinyAssert::true(isset($body['shipping_details']['expected_delivery_date']));
    }

    /** TWO-26072: shipping rate from the order's tax rows, else (option on) WooCommerce's own shipping tax class, which must reconcile. */
    private static function testShippingTaxRateComesFromShopRatesAndReconciles(): void
    {
        $row = static function (float $percent, string $shipping = 'yes', string $compound = 'no') {
            return ['rate' => $percent, 'shipping' => $shipping, 'compound' => $compound, 'label' => 'VAT'];
        };
        $standard25 = ['' => [1 => $row(25.0)]];
        $reduced12 = ['reduced-rate' => [2 => $row(12.0)]];
        $compound = ['gst-qst' => [3 => $row(5.0), 4 => $row(10.0, 'yes', 'yes')]];
        $rows25 = [[1, 25.0, false]];
        $meta = WC_Twoinc_Brand::meta_key('shipping_tax_rate');
        $stored12 = [$meta => ['rate' => 0.12, 'name' => 'VAT']];
        $placed = [WC_Twoinc_Brand::prefixed_name('order_id') => 'two-order'];
        $base = ['country' => 'GB', 'state' => '', 'postcode' => 'EC1A', 'city' => 'London'];
        $mismatch = 'refused: does not match';
        $defaults = [
            'fallback' => false, 'orderMeta' => [], 'orderTaxes' => [], 'lines' => [[10.0, 0.0, []]], 'shopClass' => null,
            'filter' => null, 'itemClasses' => [], 'products' => 1, 'shopRates' => [], 'location' => null,
        ];
        // [overrides of $defaults; lines are [net, tax, item taxes by rate id, item meta], expected rate(s) or refusal, description]
        $cases = [
            [['lines' => [[10.0, 2.5, [1 => 2.5]]], 'orderTaxes' => $rows25], 0.25, 'WC-engine-taxed shipping keeps its declared rate'],
            [['fallback' => true, 'lines' => [[10.0, 1.2, []]], 'shopClass' => 'reduced-rate', 'shopRates' => $reduced12], 0.12, 'fallback on: third-party tax with no rate row resolves from the shop shipping tax class'],
            [['lines' => [[10.0, 1.2, []]], 'shopClass' => 'reduced-rate', 'shopRates' => $reduced12], 0.0, 'fallback off: third-party tax with no rate row is sent as charged at 0%, for the API to validate'],
            [['fallback' => true, 'lines' => [[10.0, 2.5, []]], 'shopClass' => '', 'shopRates' => $standard25], 0.25, 'shop shipping tax class Standard'],
            [['fallback' => true, 'lines' => [[10.0, 1.2, []]], 'shopClass' => 'inherit', 'itemClasses' => ['reduced-rate'], 'shopRates' => $standard25 + $reduced12], 0.12, 'based on cart items takes the cart item class'],
            [['fallback' => true, 'lines' => [[10.0, 2.5, []]], 'shopClass' => 'inherit', 'itemClasses' => ['reduced-rate', ''], 'shopRates' => $standard25 + $reduced12], 0.25, 'based on cart items prefers Standard when a cart item uses it, as core does'],
            [['fallback' => true, 'lines' => [[10.0, 3.0, []]], 'shopClass' => 'reduced-rate', 'shopRates' => $reduced12], $mismatch, 'shop rate that does not match the tax charged is refused'],
            [['fallback' => true, 'lines' => [[10.0, 2.52, []]], 'shopClass' => '', 'shopRates' => $standard25], 0.25, 'rounding within the 0.02 tolerance reconciles'],
            [['lines' => [[10.0, 1.55, [1 => 0.5, 2 => 1.05]]], 'orderTaxes' => [[1, 5.0, false], [2, 10.0, true]]], 0.155, 'compound order tax rows combine as a + b + ab'],
            [['fallback' => true, 'lines' => [[10.0, 1.55, []]], 'shopClass' => 'gst-qst', 'shopRates' => $compound], 0.155, 'compound shop rates combine as a + b + ab'],
            [[], 0.0, 'zero-tax shipping stays untaxed'],
            [['fallback' => true, 'lines' => [[10.0, 2.5, []]]], $mismatch, 'taxed line, shop setting unset and no matching rate: refused, never 0%'],
            [['fallback' => true, 'lines' => [[10.0, 1.2, []]], 'shopClass' => 'reduced-rate', 'shopRates' => ['reduced-rate' => [2 => $row(12.0, 'no')]]], $mismatch, 'taxed line whose only matching rate excludes shipping is refused'],
            [['fallback' => true, 'lines' => [[10.0, 1.2, []]], 'shopClass' => 'inherit', 'shopRates' => $reduced12], $mismatch, 'based on cart items with no taxable cart item leaves shipping untaxed, so a taxed line is refused'],
            [['fallback' => true, 'lines' => [[10.0, 2.5, []]], 'shopClass' => 'inherit', 'products' => 0, 'shopRates' => $standard25], 0.25, 'based on cart items with no product items falls back to Standard, as core does'],
            [['fallback' => true, 'lines' => [[10.0, 1.2, []]], 'shopClass' => '', 'filter' => 'reduced-rate', 'shopRates' => $standard25 + $reduced12], 0.12, 'the woocommerce_shipping_tax_class filter overrides the class, as core applies it'],
            [['lines' => [[0.0, 0.0, []]]], [], 'free shipping with a coupon sends no shipping line'],
            [['fallback' => true, 'lines' => [[10.0, 2.5, [1 => 2.5]], [5.0, 0.6, []]], 'orderTaxes' => $rows25, 'shopClass' => 'reduced-rate', 'shopRates' => $reduced12], [0.25, 0.12], 'multiple shipping lines each resolve their own rate'],
            [['fallback' => true, 'lines' => [[10.0, 2.5, []]], 'shopClass' => '', 'shopRates' => $standard25, 'location' => $base], 0.25, 'guest with no address resolves at the tax location core defaults to (shop base)'],
            [['orderMeta' => $placed, 'lines' => [[10.0, 1.2, []]], 'shopClass' => 'reduced-rate', 'shopRates' => $reduced12], 0.0, 'edit sync of a placed order with no stored rate is sent as charged at 0%, without reading the shop'],
            [['fallback' => true, 'orderMeta' => $placed, 'lines' => [[10.0, 1.2, []]], 'shopClass' => 'reduced-rate', 'shopRates' => $reduced12], 0.0, 'edit sync of a placed order with no stored rate ignores the option turned on since'],
            [['orderMeta' => $placed, 'lines' => [[10.0, 3.0, [], $stored12]], 'shopClass' => 'reduced-rate', 'shopRates' => $reduced12], $mismatch, 'edit sync of a fallback order whose tax no longer reconciles with the stored rate is refused'],
            [['orderMeta' => $placed, 'lines' => [[10.0, 1.2, [], $stored12]], 'shopClass' => '', 'shopRates' => $standard25], 0.12, 'edit sync of a fallback order uses the rate stored at checkout, not live config'],
        ];

        self::assertShippingRateCases($defaults, $cases);
    }

    /**
     * TWO-26117: one row per cell of the shipping rate table. "Populated" is the shop-rates option on; the line's
     * rate row, or its absence, is what the shop recorded. Rate provided, including 0%: sent as is, unchecked.
     * No rate, control blank: sent as charged at 0%, unchecked. No rate, control populated: resolved from the
     * control and reconciled, whatever the line's tax.
     */
    private static function testShippingRateFollowsTheControlTable(): void
    {
        $shop25 = ['' => [1 => ['rate' => 25.0, 'shipping' => 'yes', 'compound' => 'no', 'label' => 'VAT']]];
        $rows = [[1, 25.0, false], [2, 0.0, false]];
        $defaults = [
            'fallback' => false, 'orderMeta' => [], 'orderTaxes' => $rows, 'lines' => [[10.0, 0.0, []]], 'shopClass' => '',
            'filter' => null, 'itemClasses' => [], 'products' => 1, 'shopRates' => $shop25, 'location' => null,
        ];
        $mismatch = 'refused: does not match';
        // [overrides of $defaults; lines are [net, tax, item taxes by rate id, item meta, tax status], expected rate or refusal, description]
        $cases = [
            [['lines' => [[10.0, 2.5, [1 => 2.5]]]], 0.25, 'rate provided, control blank: sent as declared'],
            [['fallback' => true, 'lines' => [[10.0, 2.5, [1 => 2.5]]]], 0.25, 'rate provided, control populated: sent as declared'],
            [['lines' => [[10.0, 2.0, [1 => 2.0]]]], 0.25, 'rate provided that does not reconcile, control blank: sent unchecked'],
            [['fallback' => true, 'lines' => [[10.0, 2.0, [1 => 2.0]]]], 0.25, 'rate provided that does not reconcile, control populated: sent unchecked'],
            [['lines' => [[10.0, 0.0, [2 => 0.0]]]], 0.0, 'explicit 0% rate, control blank: sent at 0%'],
            [['fallback' => true, 'lines' => [[10.0, 0.0, [2 => 0.0]]]], 0.0, 'explicit 0% rate, control populated: sent at 0%, not resolved from the control'],
            [['lines' => [[10.0, 1.2, [2 => 0.0]]]], 0.0, 'explicit 0% rate with tax charged, control blank: sent as charged, unchecked'],
            [['fallback' => true, 'lines' => [[10.0, 1.2, [2 => 0.0]]]], 0.0, 'explicit 0% rate with tax charged, control populated: sent as charged, unchecked'],
            [[], 0.0, 'no rate and no tax, control blank: sent at 0%'],
            [['fallback' => true], $mismatch, 'no rate and no tax, control populated at 25%: resolved from the control and refused'],
            [['lines' => [[10.0, 2.5, []]]], 0.0, 'no rate with tax charged, control blank: sent as charged at 0%, unchecked'],
            [['fallback' => true, 'lines' => [[10.0, 2.5, []]]], 0.25, 'no rate with tax charged, control populated: resolved from the control'],
            [['fallback' => true, 'lines' => [[10.0, 2.0, []]]], $mismatch, 'no rate with tax that does not reconcile, control populated: refused'],
            [['fallback' => true, 'lines' => [[10.0, 0.0, [], [], 'none']]], 0.0, 'non-taxable shipping method, control populated: no rate, resolves to 0% and reconciles'],
            [['fallback' => true, 'orderMeta' => ['is_vat_exempt' => 'yes']], 0.0, 'no rate, VAT-exempt buyer, control populated: resolves to 0%, as core charges it, and reconciles'],
        ];
        self::assertShippingRateCases($defaults, $cases);
    }

    private static function assertShippingRateCases(array $defaults, array $cases): void
    {
        $meta = WC_Twoinc_Brand::meta_key('shipping_tax_rate');
        $GLOBALS['__twoinc_test_tax_classes'] = ['Reduced rate', 'GST QST'];
        $failures = [];
        foreach ($cases as [$overrides, $expected, $description]) {
            $c = array_merge($defaults, $overrides);
            self::setShippingTaxShop($c['fallback'], $c['shopClass'], $c['shopRates']);
            remove_all_filters('woocommerce_shipping_tax_class');
            if ($c['filter'] !== null) {
                add_filter('woocommerce_shipping_tax_class', static function () use ($c) {
                    return $c['filter'];
                });
            }
            unset($GLOBALS['__twoinc_test_find_rates_args']);
            $order = new StubTaxOrder(self::stubTaxRows($c['orderTaxes']), $c['orderMeta'], $c['itemClasses'], $c['products']);
            $order->location = $c['location'] ?? $order->location;
            $shippings = array_map(static function ($l) {
                return new StubShippingItem(...$l);
            }, $c['lines']);

            $sent = null;
            $failures[] = self::shippingRateCaseFailure($expected, static function () use ($shippings, $order, &$sent) {
                $lines = WC_Twoinc_Helper::get_line_items([], $shippings, [], $order);
                // With no merchant handler, the default handler applies the shop-match checks after the hook (TWO-26275).
                $sent = WC_Twoinc_Helper::check_shop_match(['line_items' => $lines])['line_items'];
                return implode(',', array_column($sent, 'tax_rate'));
            }, $description);
            // Every sent line carries its tax as charged; a rate is stored only when resolved from the control at checkout.
            $placed = $c['orderMeta'][WC_Twoinc_Brand::prefixed_name('order_id')] ?? '';
            $charged = array_map(static function ($l) {
                return WC_Twoinc_Helper::round_amt($l[1]);
            }, array_values(array_filter($c['lines'], static function ($l) {
                return round($l[0], 2) || round($l[1], 2);
            })));
            if ($sent !== null && array_map('floatval', array_column($sent, 'tax_amount')) !== array_map('floatval', $charged)) {
                $failures[] = $description . ': tax not sent as charged';
            }
            foreach ($c['lines'] as $i => $l) {
                $store = $sent !== null && $c['fallback'] && !$placed && ($l[2] ?? []) === [] && !isset($l[3][$meta]) && (round($l[0], 2) || round($l[1], 2));
                if ($store !== (isset($shippings[$i]->meta[$meta]) && !isset($l[3][$meta]))) {
                    $failures[] = $description . ($store ? ': resolved rate not stored on the line' : ': rate stored on the line');
                }
            }
            $looked_up = $GLOBALS['__twoinc_test_find_rates_args'] ?? null;
            if ($looked_up !== null && $looked_up['country'] !== $order->location['country']) {
                $failures[] = $description . ': shop rates looked up away from the order tax location';
            }
            $stored = isset($c['lines'][0][3][$meta]) ? null : ($shippings[0]->meta[$meta]['rate'] ?? null);
            if (!is_string($expected) && $stored !== null && abs($stored - ((array) $expected)[0]) > 1e-9) {
                $failures[] = $description . ': stored rate is not the rate sent';
            }
        }
        remove_all_filters('woocommerce_shipping_tax_class');
        self::setShippingTaxShop(false, null, []);

        TinyAssert::same([], array_values(array_filter($failures)), "Failing cases:\n  " . implode("\n  ", array_filter($failures)));
    }

    /** TWO-26072: a refund line takes the rate of the parent line it refunds, never the refund's restamped rows. */
    private static function testRefundTaxRatesComeFromTheParentOrder(): void
    {
        $parent24 = [[1, 24.0, false]];
        $restamped = [[1, 25.5, false]];
        $meta = WC_Twoinc_Brand::meta_key('shipping_tax_rate');
        $mismatch = 'refused: does not match';
        $noParent = 'refused: Shipping "Carrier" cannot be refunded';
        $taxOnly = 'refused: "Carrier" cannot be refunded as tax alone';
        $taxOnlyProduct = 'refused: "Stub product" cannot be refunded as tax alone';
        $netOnly = 'refused: "Carrier" has no tax entered: Two refunds a line\'s net amount only together with its tax. Enter the tax refunded for this line as well.';
        $netOnlyProduct = 'refused: "Stub product" has no tax entered';
        $zeroRate = ['parentRows' => [[2, 0.0, false]], 'refundRows' => [], 'parent' => [10.0, 0.0, [2 => 0.0]], 'refund' => [-10.0, 0.0, [2 => 0.0]]];
        $defaults = ['type' => 'shipping', 'refundedId' => 5, 'parentRows' => $parent24, 'refundRows' => $restamped, 'parent' => [10.0, 2.4, [1 => 2.4]], 'refund' => [-10.0, -2.4, [1 => -2.4]], 'create' => false, 'withProduct' => false, 'catalogue' => false, 'decimals' => null];
        // [overrides of $defaults; parent and refund lines are [net, tax, item taxes by rate id, item meta], expected rate or refusal, description]
        // create: the line is built for an order request, not a refund. withProduct: the refund also returns a whole
        // product line, built first. catalogue: the product line's catalogue name differs from its order line name.
        $cases = [
            [['type' => 'line_item'], 0.24, 'product refund after a rate change keeps the charged rate'],
            [['type' => 'fee'], 0.24, 'fee refund after a rate change keeps the charged rate'],
            [[], 0.24, 'shipping refund after a rate change keeps the charged rate'],
            [['type' => 'line_item', 'refundRows' => [[1, 0.0, false]]], 0.24, 'product refund after the rate row is deleted keeps the charged rate'],
            [['type' => 'fee', 'refundRows' => [[1, 0.0, false]]], 0.24, 'fee refund after the rate row is deleted keeps the charged rate'],
            [['refundRows' => [[1, 0.0, false]]], 0.24, 'shipping refund after the rate row is deleted keeps the charged rate'],
            [['parentRows' => [[1, 5.0, false], [2, 10.0, true]], 'refundRows' => [[1, 5.0, false], [2, 0.0, false]], 'parent' => [10.0, 1.55, [1 => 0.5, 2 => 1.05]], 'refund' => [-10.0, -1.55, [1 => -0.5, 2 => -1.05]]], 0.155, 'compound shipping refund combines the parent rates'],
            [['refund' => [-10.0, -5.0, [1 => -5.0]]], 0.24, 'refund of shipping with a rate provided is sent at the charged rate, unchecked'],
            [['parentRows' => [], 'refundRows' => [], 'parent' => [10.0, 1.2, [], [$meta => ['rate' => 0.12, 'name' => 'VAT']]], 'refund' => [-10.0, -3.0, []]], $mismatch, 'refund of a fallback order whose tax does not reconcile with the stored rate is refused'],
            [['refund' => [-4.0, -0.96, [1 => -0.96]]], 0.24, 'partial shipping refund'],
            [['refund' => [0.0, -2.4, [1 => -2.4]]], $taxOnly, 'tax-only shipping refund is refused by name (TWO-26541)'],
            [['refund' => [-0.004, -2.4, [1 => -2.4]]], $taxOnly, 'shipping refund whose net rounds to zero is refused as tax-only'],
            [['refund' => [-10.0, 0.0, []]], $netOnly, 'net-only shipping refund at 24% is refused by name (TWO-26638)'],
            [['refund' => [-10.0, -0.004, [1 => -0.004]]], $netOnly, 'shipping refund whose tax rounds to zero is refused as net-only'],
            [['refund' => [-0.01, 0.0, []]], 0.24, 'net-only shipping refund with a tiny tax due (0.01 at 24%) is sent'],
            [['refund' => [-0.08, 0.0, []]], 0.24, 'net-only shipping refund whose tax due is within the 0.02 tolerance (0.08 at 24%: 0.0192) is sent'],
            [['refund' => [-0.09, 0.0, []]], 0.24, 'net-only shipping refund whose tax due rounds to the 0.02 tolerance (0.09 at 24%: 0.0216) is sent'],
            [['refund' => [-0.1045, 0.0, []]], 0.24, 'net-only shipping refund is measured on its rounded net (0.1045 sends 0.10: 0.024, not 0.0251)'],
            [['parentRows' => [[1, 10.0, false]], 'parent' => [10.0, 1.0, [1 => 1.0]], 'refund' => [-0.20, 0.0, []]], 0.10, 'net-only refund at the tolerance (0.20 at 10%: float 0.020000000000000004) is sent'],
            [['parentRows' => [[1, 25.0, false]], 'parent' => [10.0, 2.5, [1 => 2.5]], 'refund' => [-0.10, 0.0, []]], $netOnly, 'net-only refund of 0.10 at 25% (0.025, PHP rounds half up to 0.03) is refused'],
            [['parentRows' => [[1, 25.0, false]], 'parent' => [10.0, 2.5, [1 => 2.5]], 'refund' => [-0.12, 0.0, []]], $netOnly, 'net-only refund of 0.12 at 25% (0.03) is refused'],
            [['parentRows' => [], 'refundRows' => [], 'parent' => [10.0, 1.2, [], [$meta => ['rate' => 0.12, 'name' => 'VAT']]], 'refund' => [-10.0, 0.0, []]], $netOnly, 'net-only refund of a fallback order is refused at the rate stored at checkout'],
            [['refund' => [-0.6, 0.0, []], 'decimals' => 0], $netOnly, 'net-only shipping refund at 0 price decimals is measured on its rounded net (0.6 sends 1: 0.24)'],
            [['type' => 'fee', 'refund' => [0.0, -2.4, [1 => -2.4]]], $taxOnly, 'tax-only fee refund is refused by name'],
            [['type' => 'line_item', 'refund' => [0.0, -2.4, [1 => -2.4]]], $taxOnlyProduct, 'tax-only product refund is refused by name'],
            [['type' => 'line_item', 'refund' => [0.0, -2.4, [1 => -2.4]], 'catalogue' => true], $taxOnlyProduct, 'tax-only product refund names the order line, not the catalogue product'],
            [['type' => 'line_item', 'refund' => [0.0, -0.004, [1 => -0.004]]], 0.24, 'product refund of tax that rounds to zero is sent'],
            [['refund' => [0.004, -2.4, [1 => -2.4]]], $taxOnly, 'shipping refund whose positive net rounds to zero is refused as tax-only'],
            [['refund' => [-0.4, -2.0, [1 => -2.0]], 'decimals' => 0], $taxOnly, 'shipping refund whose net rounds to zero at the shop price decimals (0) is refused'],
            [['refund' => [0.0, -2.4, [1 => -2.4]], 'withProduct' => true], $taxOnly, 'refund of a whole product line and a tax-only shipping line is refused as a whole'],
            [['refund' => [0.0, 2.4, [1 => 2.4]], 'create' => true], 0.24, 'a zero-net taxed shipping line on an order request is not refused: the guard is refund-only'],
            [['parentRows' => [], 'refundRows' => [], 'parent' => [10.0, 1.2, [], [$meta => ['rate' => 0.12, 'name' => 'VAT']]], 'refund' => [-10.0, -1.2, []]], 0.12, 'refund of a fallback order uses the rate stored at checkout'],
            [['parentRows' => [], 'refundRows' => [], 'parent' => [10.0, 1.2, []], 'refund' => [-10.0, -1.2, []]], 0.0, 'refund of an order placed with no rate and no stored rate is sent as charged at 0%, without reading the shop'],
            [['parentRows' => [[2, 0.0, false]], 'refundRows' => [], 'parent' => [10.0, 0.0, [2 => 0.0]], 'refund' => [-10.0, 0.0, [2 => 0.0]]], 0.0, 'refund of shipping with an explicit 0% rate is sent at 0%, with the option on'],
            [['refundedId' => null], $noParent, 'shipping refund with no parent line (another plugin built the refund) is refused by name'],
            [['refundedId' => 6], $noParent, 'shipping refund whose parent line was deleted is refused by name'],
            [['type' => 'line_item', 'refund' => [-10.0, 0.0, []]], $netOnlyProduct, 'net-only product refund at 24% is refused by name'],
            [['type' => 'line_item', 'refund' => [-10.0, 0.0, []], 'catalogue' => true], $netOnlyProduct, 'net-only product refund names the order line, not the catalogue product'],
            [['type' => 'fee', 'refund' => [-10.0, 0.0, []]], $netOnly, 'net-only fee refund at 24% is refused by name'],
            [['type' => 'line_item', 'refund' => [-0.01, 0.0, []]], 0.24, 'net-only product refund too small to carry tax is sent'],
            [['type' => 'line_item'] + $zeroRate, 0.0, 'net-only product refund of a line charged at 0% is sent'],
            [['type' => 'fee'] + $zeroRate, 0.0, 'net-only fee refund of a line charged at 0% is sent'],
            [['refund' => [-10.0, 0.0, []], 'withProduct' => true], $netOnly, 'refund of a whole product line and a net-only shipping line is refused as a whole'],
            [['type' => 'line_item', 'refundedId' => null], 0.24, 'product refund with no parent line keeps its own tax rows'],
        ];

        // Option on: after placement only stored data decides, so it must change nothing.
        self::setShippingTaxShop(true, 'reduced-rate', ['reduced-rate' => [2 => ['rate' => 12.0, 'shipping' => 'yes', 'compound' => 'no', 'label' => 'VAT']]]);
        $failures = [];
        foreach ($cases as [$overrides, $expected, $description]) {
            $c = array_merge($defaults, $overrides);
            [$net, $tax, $taxes] = $c['refund'];
            $itemMeta = $c['refundedId'] ? ['_refunded_item_id' => $c['refundedId']] : [];
            if ($c['type'] === 'line_item') {
                $item = new StubProductLineItem(['line_total' => $net, 'line_subtotal' => $net, 'line_tax' => $tax, 'taxes' => $taxes, 'meta' => $itemMeta]);
            } else {
                $item = new StubShippingItem($net, $tax, $taxes, $itemMeta);
            }
            $parent = new StubTaxOrder(self::stubTaxRows($c['parentRows']), [WC_Twoinc_Brand::prefixed_name('order_id') => 'two-order'], [], 1, [5 => new StubShippingItem(...$c['parent'])]);
            if ($c['catalogue']) {
                $item['data'] = new class () extends StubProduct {
                    public function get_name()
                    {
                        return 'Catalogue name';
                    }

                    public function get_description()
                    {
                        return '';
                    }

                    public function get_sku()
                    {
                        return '';
                    }
                };
            }
            $refundItems = [$c['type'] => [$item]];
            if ($c['withProduct']) {
                $refundItems['line_item'] = [new StubProductLineItem(['line_total' => -10.0, 'line_subtotal' => -10.0, 'line_tax' => -2.4, 'taxes' => [1 => -2.4], 'meta' => ['_refunded_item_id' => 5]])];
            }
            $refund = new StubRefund($refundItems, self::stubTaxRows($c['refundRows']));
            $GLOBALS['__twoinc_test_price_decimals'] = $c['decimals'];
            if ($c['decimals'] === null) {
                unset($GLOBALS['__twoinc_test_price_decimals']);
            }

            $failures[] = self::shippingRateCaseFailure($expected, static function () use ($refund, $parent, $item, $net, $tax, $c) {
                $lines = $c['create']
                    ? WC_Twoinc_Helper::get_line_items([], [$item], [], $parent, false, null, $rates, false)
                    : WC_Twoinc_Helper::check_shop_match(WC_Twoinc_Helper::compose_twoinc_refund($refund, $net + $tax, $parent))['line_items'];
                if (round(array_sum(array_column($lines, 'gross_amount')), 2) !== round($net + $tax, 2)) {
                    return 'lines that do not sum to the refund';
                }
                return $lines[0]['tax_rate'];
            }, $description);
        }
        unset($GLOBALS['__twoinc_test_price_decimals']);
        self::setShippingTaxShop(false, null, []);

        TinyAssert::same([], array_values(array_filter($failures)), "Failing cases:\n  " . implode("\n  ", array_filter($failures)));
    }

    /** TWO-26072: callers written against 2.x keep working after the 4.2.0 signature changes. */
    private static function testTaxHelpersKeepTheirPre300CallForms(): void
    {
        $order = new StubTaxOrder(self::stubTaxRows([[1, 25.0, false]]), [], [], 1, [5 => new StubShippingItem(10.0, 2.5, [1 => 2.5])]);
        $GLOBALS['__twoinc_test_wc_orders'][7] = $order;
        $refund = new StubRefund(['shipping' => [new StubShippingItem(-10.0, -2.5, [1 => -2.5], ['_refunded_item_id' => 5])]], []);
        try {
            $subtotals = WC_Twoinc_Helper::get_tax_subtotals([], [new StubShippingItem(10.0, 2.5, [1 => 2.5])], [], $order);
            $body = WC_Twoinc_Helper::compose_twoinc_refund($refund, -12.5, 'SEK');
        } catch (Throwable $e) {
            TinyAssert::same('no error', get_class($e) . ': ' . $e->getMessage(), 'pre-4.2.0 call forms');
            return;
        } finally {
            unset($GLOBALS['__twoinc_test_wc_orders'][7]);
        }
        TinyAssert::same(WC_Twoinc_Helper::round_rate(0.25), $subtotals[0]['tax_rate'], 'get_tax_subtotals resolves shipping rates when none are passed');
        TinyAssert::same('SEK', $body['currency'], 'a currency third argument is still the currency');
        TinyAssert::same(WC_Twoinc_Helper::round_rate(0.25), $body['line_items'][0]['tax_rate'], 'a currency third argument still takes rates from the parent order');
    }

    private static function setShippingTaxShop(bool $fallback, ?string $shopClass, array $shopRates): void
    {
        $GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('shipping_tax_from_shop_rates')] = $fallback ? 'yes' : 'no';
        $GLOBALS['__twoinc_test_find_rates'] = $shopRates;
        unset($GLOBALS['__twoinc_test_options']['woocommerce_shipping_tax_class']);
        if ($shopClass !== null) {
            $GLOBALS['__twoinc_test_options']['woocommerce_shipping_tax_class'] = $shopClass;
        }
    }

    private static function stubTaxRows(array $rows): array
    {
        return array_map(static function ($r) {
            return new StubOrderTaxItem(...$r);
        }, $rows);
    }

    /** @param float|float[]|string $expected rate(s), or 'refused: <text>' */
    private static function shippingRateCaseFailure($expected, callable $run, string $description): ?string
    {
        try {
            $actual = $run();
        } catch (Exception $e) {
            $actual = 'refused: ' . $e->getMessage();
        } catch (Throwable $e) {
            $actual = get_class($e) . ': ' . $e->getMessage();
        }
        if (is_string($expected)) {
            $ok = strpos($actual, 'refused: ') === 0 && strpos($actual, substr($expected, 9)) !== false;
        } else {
            $expected = implode(',', array_map([WC_Twoinc_Helper::class, 'round_rate'], (array) $expected));
            $ok = $actual === $expected;
        }
        return $ok ? null : sprintf('%s: expected %s, got %s', $description, $expected, $actual);
    }

    /** TWO-26072: the plugin's own shipping tax class setting is gone, and an upgraded install drops its stored value. */
    private static function testDefaultShippingTaxClassSettingIsRemoved(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }
        };
        $gateway->init_form_fields();
        TinyAssert::same(false, array_key_exists('default_shipping_tax_class', $gateway->form_fields), 'no admin field');

        $key = $gateway->get_option_key();
        $drop = new ReflectionMethod(WC_Twoinc::class, 'drop_removed_settings');
        $drop->setAccessible(true);
        $GLOBALS['__twoinc_test_options'][$key] = ['default_shipping_tax_class' => 'reduced-rate', 'api_key' => 'keep-me'];
        $GLOBALS['__twoinc_test_logs'] = [];
        $gateway->init_settings();
        $drop->invoke($gateway);
        TinyAssert::same(['api_key' => 'keep-me'], $GLOBALS['__twoinc_test_options'][$key], 'stored value dropped on upgrade');
        self::assertLogged('notice', '"reduced-rate"');
    }

    private static function testLegacyOrderCreateFilterRunsBeforeOrderPayload(): void
    {
        $payload_saw_legacy = null;
        add_filter('two_order_create', static function ($payload) {
            $payload['legacy_marker'] = 'yes';
            return $payload;
        });
        add_filter('twoinc_order_payload', static function ($payload, $order) use (&$payload_saw_legacy) {
            $payload_saw_legacy = isset($payload['legacy_marker']);
            $payload['new_marker'] = 'yes';
            return $payload;
        }, 10, 2);

        $body = self::composeOrder();

        TinyAssert::same(true, $payload_saw_legacy, 'twoinc_order_payload must see two_order_create result');
        TinyAssert::same('yes', $body['legacy_marker']);
        TinyAssert::same('yes', $body['new_marker']);
    }

    private static function testMetaKeysDeriveFromBrandPrefix(): void
    {
        TinyAssert::same('_twoinc_order_reference', WC_Twoinc_Brand::meta_key('order_reference'));
        TinyAssert::same('twoinc_order_id', WC_Twoinc_Brand::prefixed_name('order_id'));

        WC_Twoinc_Brand::reset();
        self::useTestbrand();

        // Live stores hold data under the overlay's prefix — the keys
        // must follow the brand, not the literal
        TinyAssert::same('_testbrand_order_reference', WC_Twoinc_Brand::meta_key('order_reference'));
        TinyAssert::same('testbrand_company_id', WC_Twoinc_Brand::prefixed_name('company_id'));
    }

    private static function testConfirmationUrlParamsDeriveFromBrandPrefix(): void
    {
        self::useTestbrand();

        $body = self::composeOrder();
        $url = $body['merchant_urls']['merchant_confirmation_url'];

        TinyAssert::true(strpos($url, 'testbrand_order_reference=test-order-reference') !== false, $url);
        TinyAssert::true(strpos($url, 'testbrand_csrf_token=') !== false, $url);
    }

    private static function testAvailabilityGateAbsentForTwoBrand(): void
    {
        // No WC() cart/customer set up: with no gate configured the
        // filter must not even look at them
        $gateways = ['woocommerce-gateway-tillit' => 'gw'];

        TinyAssert::same($gateways, self::gateway()->apply_brand_availability_gate($gateways));
    }

    private static function testAvailabilityGateRemovesGatewayWhenUnmet(): void
    {
        self::useTestbrand();
        WC()->cart = new StubCart(249.99);
        WC()->customer = new StubCustomer('NL');
        $GLOBALS['__twoinc_test_currency'] = 'EUR';

        $gateways = ['woocommerce-gateway-testbrand' => 'gw', 'other' => 'x'];
        $result = self::gateway(self::EUR_250_NET)->apply_brand_availability_gate($gateways);

        TinyAssert::true(!isset($result['woocommerce-gateway-testbrand']));
        TinyAssert::same('x', $result['other']);
    }

    private static function testAvailabilityGateKeepsGatewayAtExactMinimum(): void
    {
        self::useTestbrand();
        WC()->cart = new StubCart(250.0);
        WC()->customer = new StubCustomer('NL');
        $GLOBALS['__twoinc_test_currency'] = 'EUR';

        $gateways = ['woocommerce-gateway-testbrand' => 'gw'];
        $result = self::gateway(self::EUR_250_NET)->apply_brand_availability_gate($gateways);

        // The minimum is inclusive: an exactly-minimum basket passes
        TinyAssert::same('gw', $result['woocommerce-gateway-testbrand']);
    }

    private static function testAvailabilityGateComparesNetNotGross(): void
    {
        self::useTestbrand();
        WC()->customer = new StubCustomer('NL');
        $GLOBALS['__twoinc_test_currency'] = 'EUR';
        $gateways = ['woocommerce-gateway-testbrand' => 'gw'];

        // EUR 302.50 gross with EUR 52.50 tax is exactly EUR 250 net: passes
        WC()->cart = new StubCart(302.50, 52.50);
        $result = self::gateway(self::EUR_250_NET)->apply_brand_availability_gate($gateways);
        TinyAssert::same('gw', $result['woocommerce-gateway-testbrand']);

        // EUR 250 gross with tax is below EUR 250 net: the credit check
        // would decline it, so the gate must hide the method
        WC()->cart = new StubCart(250.0, 43.39);
        $result = self::gateway(self::EUR_250_NET)->apply_brand_availability_gate($gateways);
        TinyAssert::true(!isset($result['woocommerce-gateway-testbrand']));
    }

    /**
     * TWO-27178: WooCommerce's Blocks registry asks the gate during init,
     * before wp_loaded, when reading the cart is "called incorrectly". The
     * gate leaves the cart alone then and judges what it can without it.
     */
    private static function testAvailabilityGateLeavesTheCartAloneBeforeWpLoaded(): void
    {
        self::useTestbrand();
        $GLOBALS['__twoinc_test_currency'] = 'EUR';
        $cases = [
            // [wp_loaded fired, billing country, offered, cart read, description]
            [false, 'NL', true, false, 'before wp_loaded a basket below the minimum is not judged'],
            [false, 'DE', false, false, 'before wp_loaded the billing-country gate still judges'],
            [true, 'NL', false, true, 'after wp_loaded the minimum judges the basket'],
        ];
        foreach ($cases as [$loaded, $country, $offered, $read, $description]) {
            $GLOBALS['__twoinc_test_actions_done']['wp_loaded'] = $loaded ? 1 : 0;
            WC()->cart = new class (100.0) extends StubCart {
                public $read = false;

                public function is_empty()
                {
                    $this->read = true;
                    return parent::is_empty();
                }
            };
            WC()->customer = new StubCustomer($country);

            $result = self::gateway(self::EUR_250_NET)->apply_brand_availability_gate(['woocommerce-gateway-testbrand' => 'gw']);

            TinyAssert::same($offered, isset($result['woocommerce-gateway-testbrand']), $description . ': offered');
            TinyAssert::same($read, WC()->cart->read, $description . ': cart read');
        }
        $GLOBALS['__twoinc_test_actions_done']['wp_loaded'] = 1;
    }

    private static function testPaymentValidationErrorFilterVetoes(): void
    {
        TinyAssert::same(null, self::gateway()->get_brand_payment_validation_error(42));

        add_filter('twoinc_payment_validation_error', static function ($error, $order_id) {
            return 'You must first accept the payment terms (order ' . $order_id . ')';
        }, 10, 2);

        TinyAssert::same(
            'You must first accept the payment terms (order 42)',
            self::gateway()->get_brand_payment_validation_error(42)
        );
    }

    private static function testAvailabilityGateRestrictsBillingCountry(): void
    {
        // The brand gate's billing-country restriction stands alone now
        // that the minimum is API-resolved: an over-minimum basket from
        // an unsupported country is still gated.
        self::useTestbrand();
        WC()->cart = new StubCart(1000.0);
        WC()->customer = new StubCustomer('DE');
        $GLOBALS['__twoinc_test_currency'] = 'EUR';

        $gateways = ['woocommerce-gateway-testbrand' => 'gw'];
        $result = self::gateway(self::EUR_250_NET)->apply_brand_availability_gate($gateways);

        TinyAssert::true(!isset($result['woocommerce-gateway-testbrand']));
    }

    private static function testSupportedBuyerCountriesNormalisesApiField(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public $responses = [];

            public function __construct()
            {
            }

            public function get_merchant_id()
            {
                return 'mid';
            }

            public function get_option($key, $empty_value = null)
            {
                return $key === 'api_key' ? 'key' : ($empty_value ?? '');
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                return array_shift($this->responses);
            }
        };

        $checked = WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on');
        $attempted = WC_Twoinc_Brand::prefixed_name('merchant_record_attempted_on');

        // Absent means the API predates its own enforcement (unrestricted);
        // present means the merchant's answer is authoritative, including
        // when that answer restricts to nothing.
        $cases = [
            [[], null, 'field absent leaves the merchant unrestricted'],
            [['supported_buyer_countries' => null], [], 'field present but null supports no country'],
            [['supported_buyer_countries' => []], [], 'empty list supports no country'],
            [['supported_buyer_countries' => 'NL'], [], 'a scalar supports no country'],
            [['supported_buyer_countries' => ['NL', 'DE']], ['NL', 'DE'], 'uppercase codes'],
            [['supported_buyer_countries' => ['nl', 'De']], ['NL', 'DE'], 'lowercase normalised'],
            [['supported_buyer_countries' => ['NL', 'nl']], ['NL'], 'duplicates collapsed'],
            [['supported_buyer_countries' => ['NL', 'NLD', 7, '']], ['NL'], 'unusable entries dropped'],
            [['supported_buyer_countries' => ['NLD', 7]], [], 'a list of only unusable entries supports no country'],
        ];

        foreach ($cases as $case) {
            list($record, $expected, $description) = $case;
            WC_Twoinc::reset_merchant_record_memo();
            unset($GLOBALS['__twoinc_test_options'][$checked], $GLOBALS['__twoinc_test_options'][$attempted]);
            $gateway->responses = [['response' => ['code' => 200], 'body' => json_encode($record)]];

            TinyAssert::same($expected, $gateway->get_supported_buyer_countries(), $description);

            // Every outcome is cached, and each must survive the option
            // round trip distinctly — the common unrestricted case must not
            // cost an API call per checkout render, and a stored empty
            // allowlist must not read back as no allowlist.
            $gateway->responses = [];
            TinyAssert::same($expected, $gateway->get_supported_buyer_countries(), $description . ', served from cache');
        }

        WC_Twoinc::reset_merchant_record_memo();
        unset($GLOBALS['__twoinc_test_options'][$checked], $GLOBALS['__twoinc_test_options'][$attempted]);
        $GLOBALS['__twoinc_test_logs'] = [];
        $gateway->responses = [['response' => ['code' => 200], 'body' => json_encode(['supported_buyer_countries' => 'NL'])]];
        $gateway->get_supported_buyer_countries();
        // Distinct from an empty list, which is the merchant's own answer.
        self::assertLogged('warning', 'supported_buyer_countries is a string, not a list');

        // A failed refresh keeps the last-known-good allowlist rather than blanking it.
        WC_Twoinc::reset_merchant_record_memo();
        unset($GLOBALS['__twoinc_test_options'][$checked], $GLOBALS['__twoinc_test_options'][$attempted]);
        $gateway->responses = [['response' => ['code' => 200], 'body' => json_encode(['supported_buyer_countries' => ['NL']])]];
        TinyAssert::same(['NL'], $gateway->get_supported_buyer_countries());
        WC_Twoinc::reset_merchant_record_memo();
        unset($GLOBALS['__twoinc_test_options'][$checked], $GLOBALS['__twoinc_test_options'][$attempted]);
        $gateway->responses = [new WP_Error('http_request_failed', 'down')];
        TinyAssert::same(['NL'], $gateway->get_supported_buyer_countries(), 'a failed fetch keeps the last-known allowlist');
    }

    private static function testAvailabilityGateJudgesMerchantBuyerCountryAllowlist(): void
    {
        // TWO-40. No brand gate on the Two brand, so the merchant allowlist
        // judges alone here.
        $GLOBALS['__twoinc_test_currency'] = 'EUR';
        $gateways = ['woocommerce-gateway-tillit' => 'gw'];

        $cases = [
            [null, 'DE', '', true, 'no allowlist: every country allowed'],
            [null, '', '', true, 'no allowlist and no country to judge: still available'],
            [['NL', 'DE'], 'DE', '', true, 'billing country on the allowlist'],
            [['NL'], 'DE', '', false, 'billing country off the allowlist'],
            [['NL'], 'nl', '', true, 'lowercase billing country matches'],
            [['NL'], '', 'NL', true, 'shipping country used when billing is unset'],
            [['NL'], '', 'DE', false, 'shipping fallback off the allowlist'],
            [['NL'], 'NL', 'DE', true, 'billing wins over shipping'],
            [['NL'], 'DE', 'NL', false, 'billing wins over shipping when it fails'],
            [['NL'], '', '', false, 'restricted with no country to judge: withheld'],
            [[], 'NL', '', false, 'an allowlist of no countries withholds everywhere'],
            [[], '', '', false, 'an allowlist of no countries withholds with no country either'],
        ];

        foreach ($cases as $case) {
            list($allowlist, $billing, $shipping, $expected, $description) = $case;
            WC()->cart = new StubCart(1000.0);
            WC()->customer = new StubCustomer($billing, $shipping);
            $result = self::gateway(self::EUR_250_NET, $allowlist)->apply_brand_availability_gate($gateways);
            TinyAssert::same($expected, isset($result['woocommerce-gateway-tillit']), $description);
        }
    }

    private static function testMerchantBuyerCountryAllowlistIntersectsBrandGate(): void
    {
        // TWO-40: the two country mechanisms are independent gates, ANDed —
        // the brand fixture restricts billing to NL, and neither gate reads
        // the other.
        self::useTestbrand();
        $GLOBALS['__twoinc_test_currency'] = 'EUR';
        $gateways = ['woocommerce-gateway-testbrand' => 'gw'];

        $cases = [
            [null, 'NL', true, 'brand allows, no merchant allowlist'],
            [['NL', 'DE'], 'NL', true, 'both gates allow'],
            [['DE'], 'NL', false, 'brand allows, merchant allowlist does not'],
            [['NL', 'DE'], 'DE', false, 'merchant allowlist allows, brand gate does not'],
            [['SE'], 'DE', false, 'neither gate allows'],
        ];

        foreach ($cases as $case) {
            list($allowlist, $billing, $expected, $description) = $case;
            WC()->cart = new StubCart(1000.0);
            WC()->customer = new StubCustomer($billing);
            $result = self::gateway(self::EUR_250_NET, $allowlist)->apply_brand_availability_gate($gateways);
            TinyAssert::same($expected, isset($result['woocommerce-gateway-testbrand']), $description);
        }
    }

    private static function testBuyerCountrySupportJudgesEachAllowlistState(): void
    {
        $cases = [
            [null, 'DE', true, 'no allowlist allows any country'],
            [null, '', true, 'no allowlist allows an unresolved country'],
            [['NL', 'DE'], 'DE', true, 'country on the allowlist'],
            [['NL'], ' nl ', true, 'padded lowercase country matches'],
            [['NL'], 'DE', false, 'country off the allowlist'],
            [['NL'], '', false, 'restricted merchant, unresolved country'],
            [[], 'NL', false, 'allowlist of no countries allows nothing'],
            [[], '', false, 'allowlist of no countries with no country either'],
        ];

        foreach ($cases as $case) {
            list($allowlist, $country, $expected, $description) = $case;
            TinyAssert::same(
                $expected,
                self::gateway(null, $allowlist)->is_buyer_country_supported($country),
                $description
            );
        }
    }

    /** A gateway whose only live behaviour is the buyer-country allowlist. */
    private static function buyerCountryGateway(?array $allowlist)
    {
        return new class ($allowlist) extends WC_Twoinc {
            public $calls = [];
            /** Canned make_request() reply; null keeps the bare 200 below. */
            public $response = null;
            /** The terms the account offers and the admin ticks; empty offers none. */
            public $offered = [30];
            private $allowlist;

            public function __construct($allowlist)
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
                $this->allowlist = $allowlist;
            }

            public function get_merchant_id()
            {
                return 'mid';
            }

            public function get_merchant_available_terms(): array
            {
                return $this->offered;
            }

            public function get_option($key, $empty_value = null)
            {
                if ($key === 'payment_terms_days') {
                    return $this->offered;
                }
                return $key === 'api_key' ? 'key' : ($empty_value ?? '');
            }

            public function get_supported_buyer_countries()
            {
                return $this->allowlist;
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                $this->calls[] = $endpoint;
                return $this->response ?? ['response' => ['code' => 200], 'body' => '{}'];
            }
        };
    }

    /**
     * Given the address-area company search mounts on WooCommerce's own
     * company row; When a store keeps that row hidden; Then it is revealed for
     * the Blocks checkout alone.
     */
    private static function testBlocksCompanyRowRevealedOnlyWhereTheSearchNeedsIt(): void
    {
        $cases = [
            ['hidden', 'yes', true, [], 'optional', 'Blocks checkout with the search in the address'],
            ['hidden', 'no', true, [], 'hidden', 'search relocated to the payment tile'],
            ['hidden', 'yes', false, [], 'hidden', 'a page that is not a Blocks checkout'],
            ['hidden', 'yes', true, ['woocommerce/cart'], 'hidden', 'a Blocks page without the checkout block'],
            ['optional', 'yes', true, [], 'optional', 'a store that already shows the row'],
            ['required', 'yes', true, [], 'required', 'a store that requires the row'],
        ];

        foreach ($cases as $case) {
            list($stored, $enabled, $singular, $blocks, $expected, $description) = $case;

            $GLOBALS['__twoinc_test_is_singular'] = $singular;
            $GLOBALS['__twoinc_test_page_blocks'] = $blocks ?: ['woocommerce/checkout'];

            TinyAssert::same(
                $expected,
                (new WC_Twoinc_Checkout(self::companySearchGateway($enabled)))->reveal_blocks_company_field($stored),
                $description
            );
        }

        unset($GLOBALS['__twoinc_test_is_singular'], $GLOBALS['__twoinc_test_page_blocks']);
    }

    /**
     * Given a Checkout block that reads its company row from its own
     * showCompanyField attribute (WooCommerce 7.6); When it renders; Then the
     * row is revealed exactly where the option filter reveals it (TWO-27186).
     */
    private static function testBlocksCompanyAttributeRevealedOnlyWhereTheSearchNeedsIt(): void
    {
        $checkout = ['blockName' => 'woocommerce/checkout', 'attrs' => []];
        $shown = ['blockName' => 'woocommerce/checkout', 'attrs' => ['showCompanyField' => true, 'requireCompanyField' => false]];
        $shownRequired = ['blockName' => 'woocommerce/checkout', 'attrs' => ['showCompanyField' => true, 'requireCompanyField' => true]];
        $cases = [
            [$checkout, 'yes', true, [], $shown, 'an empty Checkout block with the search in the address'],
            [
                ['blockName' => 'woocommerce/checkout', 'attrs' => ['showCompanyField' => false, 'requireCompanyField' => false]],
                'yes', true, [], $shown, 'a saved block with the row hidden',
            ],
            [
                ['blockName' => 'woocommerce/checkout', 'attrs' => ['showCompanyField' => false, 'requireCompanyField' => true]],
                'yes', true, [], $shown, 'a saved block with the row hidden but required is revealed optional',
            ],
            [['blockName' => 'woocommerce/checkout'], 'yes', true, [], $shown, 'a parsed block with no attrs key'],
            [$checkout, 'no', true, [], $checkout, 'search relocated to the payment tile'],
            [$checkout, 'yes', false, [], $checkout, 'a page that is not a Blocks checkout'],
            [$checkout, 'yes', true, ['woocommerce/cart'], $checkout, 'a Blocks page without the checkout block'],
            [
                ['blockName' => 'woocommerce/cart', 'attrs' => []], 'yes', true, [],
                ['blockName' => 'woocommerce/cart', 'attrs' => []], 'another block on the checkout page',
            ],
            [$shownRequired, 'yes', true, [], $shownRequired, 'a block that already shows the row is left as the merchant saved it'],
            ['<p>not a parsed block</p>', 'yes', true, [], '<p>not a parsed block</p>', 'a value that is not a parsed block'],
            [$checkout, 'yes', true, [], $checkout, 'no API key', ['', 'mid']],
            [$checkout, 'yes', true, [], $checkout, 'no merchant id', ['key', '']],
        ];

        // Registered at plugins_loaded, so the handler finds the gateway itself rather than being handed one.
        $prop = new ReflectionProperty(WC_Twoinc::class, 'instance');
        $prop->setAccessible(true);

        foreach ($cases as $case) {
            list($block, $enabled, $singular, $blocks, $expected, $description) = $case;
            list($api_key, $merchant_id) = $case[6] ?? ['key', 'mid'];

            $GLOBALS['__twoinc_test_is_singular'] = $singular;
            $GLOBALS['__twoinc_test_page_blocks'] = $blocks ?: ['woocommerce/checkout'];
            $prop->setValue(null, self::companySearchGateway($enabled, $api_key, $merchant_id));

            TinyAssert::same($expected, WC_Twoinc_Checkout::reveal_blocks_company_attribute($block), $description);
        }

        $prop->setValue(null, null);
        unset($GLOBALS['__twoinc_test_is_singular'], $GLOBALS['__twoinc_test_page_blocks']);
    }

    /**
     * TWO-27227: given a store's own company field setting; When the gateway
     * is switched off; Then the Blocks option, the Checkout block's attributes
     * and the classic billing and shipping fields are left as the merchant set
     * them, hidden included; switching it back on reveals a hidden row again.
     */
    private static function testADisabledGatewayLeavesTheStoresCompanyFieldAsSet(): void
    {
        $GLOBALS['__twoinc_test_is_singular'] = true;
        $GLOBALS['__twoinc_test_page_blocks'] = ['woocommerce/checkout'];
        $prop = new ReflectionProperty(WC_Twoinc::class, 'instance');
        $prop->setAccessible(true);

        // Each store setting as the Checkout block's attributes and as the
        // classic field WooCommerce core hands over (none when hidden).
        $blockInput = ['hidden' => [false, false], 'optional' => [true, false], 'required' => [true, true]];
        $classicInput = [
            'hidden' => null,
            'optional' => ['label' => 'Company', 'required' => false],
            'required' => ['label' => 'Company', 'required' => true],
        ];
        $observe = static function (WC_Twoinc $gateway, string $setting) use ($prop, $blockInput, $classicInput): array {
            $prop->setValue(null, $gateway);
            $checkout = new WC_Twoinc_Checkout($gateway);
            [$show, $require] = $blockInput[$setting];
            $block = WC_Twoinc_Checkout::reveal_blocks_company_attribute([
                'blockName' => 'woocommerce/checkout',
                'attrs' => ['showCompanyField' => $show, 'requireCompanyField' => $require],
            ]);
            $fields = ['billing' => [], 'shipping' => []];
            if ($classicInput[$setting] !== null) {
                $fields['billing']['billing_company'] = $classicInput[$setting];
                $fields['shipping']['shipping_company'] = $classicInput[$setting];
            }
            $fields = $checkout->update_company_fields($fields);
            $classic = static function ($field) use ($classicInput, $setting): string {
                if ($field === null) {
                    return 'absent';
                }
                if ($field === $classicInput[$setting]) {
                    return 'as set';
                }
                return $field['required'] === false ? 'added optional' : 'added required';
            };

            return [
                $checkout->reveal_blocks_company_field($setting),
                [$block['attrs']['showCompanyField'], $block['attrs']['requireCompanyField']],
                $classic($fields['billing']['billing_company'] ?? null),
                $classic($fields['shipping']['shipping_company'] ?? null),
            ];
        };

        // [store setting, Turn on/off in order, Blocks option, Checkout block [show, require], classic fields, why].
        $cases = [
            ['hidden', ['yes'], 'optional', [true, false], 'added optional', 'on: a hidden row is revealed optional'],
            ['optional', ['yes'], 'optional', [true, false], 'as set', 'on: an optional row is left as set'],
            ['required', ['yes'], 'required', [true, true], 'as set', 'on: a required row is left as set'],
            ['hidden', ['no'], 'hidden', [false, false], 'absent', 'off: a hidden row stays hidden'],
            ['optional', ['no'], 'optional', [true, false], 'as set', 'off: an optional row is left as set'],
            ['required', ['no'], 'required', [true, true], 'as set', 'off: a required row is left as set'],
            ['hidden', ['no', 'yes'], 'optional', [true, false], 'added optional', 'switched back on: a hidden row is revealed again'],
        ];
        foreach ($cases as [$setting, $states, $option, $attrs, $classic, $description]) {
            $gateway = self::companySearchGateway('yes');
            foreach ($states as $state) {
                $gateway->enabled = $state;
                $observed = $observe($gateway, $setting);
            }
            TinyAssert::same([$option, $attrs, $classic, $classic], $observed, $description);
        }

        $prop->setValue(null, null);
        unset($GLOBALS['__twoinc_test_is_singular'], $GLOBALS['__twoinc_test_page_blocks']);
    }

    /** A gateway switched on (Turn on/off) unless told otherwise, with company search $enabled. */
    private static function companySearchGateway(string $enabled, string $api_key = 'key', string $merchant_id = 'mid'): WC_Twoinc
    {
        return new class ($enabled, $api_key, $merchant_id) extends WC_Twoinc {
            public $search_enabled;
            private $test_api_key;
            private $test_merchant_id;

            public function __construct($enabled, $api_key, $merchant_id)
            {
                $this->enabled = 'yes';
                $this->search_enabled = $enabled;
                $this->test_api_key = $api_key;
                $this->test_merchant_id = $merchant_id;
            }

            public function get_enable_company_search()
            {
                return $this->search_enabled;
            }

            public function get_option($key, $empty_value = null)
            {
                return $key === 'api_key' ? $this->test_api_key : ($empty_value ?? '');
            }

            public function get_merchant_id()
            {
                return $this->test_merchant_id;
            }
        };
    }

    /**
     * Given the surcharge cart fee only applies to the chosen payment method;
     * When a Blocks tile reports its own selection; Then the session follows
     * it, and never another gateway's.
     */
    private static function testBlocksTileChoiceDrivesTheSurchargeGate(): void
    {
        $id = WC_Twoinc_Brand::get('gateway_id');
        $cases = [
            [['active' => true], '', $id, 'the tile became the buyer\'s choice'],
            [['active' => true], 'cod', $id, 'switching to the tile from another method'],
            [['active' => false], $id, '', 'the buyer left the tile'],
            [['active' => false], 'cod', 'cod', 'another gateway\'s choice is left alone'],
            [[], $id, '', 'a payload naming no state'],
        ];

        foreach ($cases as $case) {
            list($payload, $before, $expected, $description) = $case;

            WC()->session = new StubSession();
            WC()->session->set('chosen_payment_method', $before);
            WC_Twoinc::set_blocks_chosen_method($payload);

            TinyAssert::same(
                $expected,
                WC()->session->get('chosen_payment_method'),
                $description
            );
        }
    }

    /**
     * Given a guard in process_payment refuses the order; When the Store API
     * ran it; Then the return must be WooCommerce's failure array.
     *
     * The Store API array_merge()s this return into its payment
     * details, so a null is a fatal TypeError and the buyer sees a critical
     * error instead of the reason.
     */
    private static function testProcessPaymentGuardsReturnAFailureArray(): void
    {
        $consent = [WC_Twoinc::TERMS_CONSENT_FIELD => '1'];
        $cases = [
            ['not_two', [], null, 'cannot be paid with Two', 'order is not a Two order'],
            ['veto', $consent + ['company_id' => '923456789'], null, 'Brand says no.', 'brand overlay vetoed payment'],
            ['plain', ['company_id' => '923456789'], null, 'must accept payment terms', 'the terms consent was not given'],
            ['currency', $consent + ['company_id' => '923456789'], null, 'not available for orders in CHF', 'the order is in a currency Two does not invoice in'],
            ['no_terms', $consent + ['company_id' => '923456789'], null, 'has no payment term available', 'no payment term is offered, so no term anyone chose could be booked'],
            ['plain', $consent + ['company_id' => ''], null, 'select your company', 'no company captured'],
            ['country', $consent + ['company_id' => '923456789', 'billing_country' => 'DE'], null, 'not available for this order', 'buyer country off the allowlist'],
            ['declined', $consent + ['company_id' => '923456789'], null, 'not available for this order', 'order intent declined this company'],
            ['plain', $consent + ['company_id' => '923456789'], new WP_Error('http', 'down'), 'Failed to request order creation', 'transport failed'],
            ['plain', $consent + ['company_id' => '923456789'], ['response' => ['code' => 400], 'body' => '{}'], 'not available for this order', 'API rejected the payload'],
            ['plain', $consent + ['company_id' => '923456789'], ['response' => ['code' => 200], 'body' => '{"status":"REJECTED"}'], 'not available for this order', 'API declined the order'],
            ['plain', $consent + ['company_id' => '923456789'], ['result' => 'failure', 'message' => 'upstream refused'], 'upstream refused', 'the transport reported its own failure'],
        ];

        foreach ($cases as $case) {
            list($mode, $post, $response, $expected_message, $description) = $case;

            $order = new class extends StubOrder {
                public $saved_meta = [];
                public $currency = 'NOK';

                public function get_currency()
                {
                    return $this->currency;
                }

                public function update_meta_data($key, $value)
                {
                    $this->saved_meta[$key] = $value;
                }

                public function save()
                {
                }

                public function set_billing_country($value)
                {
                }

                public function set_billing_company($value)
                {
                }

                public function set_billing_phone($value)
                {
                }
            };
            $order->payment_method = $mode === 'not_two' ? 'cod' : WC_Twoinc_Brand::get('gateway_id');
            $order->currency = $mode === 'currency' ? 'CHF' : 'NOK';

            $GLOBALS['__twoinc_test_wc_orders'] = [42 => $order];
            $GLOBALS['__twoinc_test_notices'] = [];
            $GLOBALS['__twoinc_test_logs'] = [];
            // Verdicts outlive the session object (TWO-27353): each case starts clean.
            self::clearIntentVerdicts();
            WC()->session = new StubSession();
            if ($mode === 'declined') {
                WC_Twoinc::record_order_intent_verdict('923456789', false);
            }
            if ($mode === 'veto') {
                add_filter('twoinc_payment_validation_error', static function () {
                    return 'Brand says no.';
                });
            }
            $_POST = $post;

            $gateway = self::buyerCountryGateway($mode === 'country' ? ['NL'] : null);
            $gateway->response = $response;
            if ($mode === 'no_terms') {
                $gateway->offered = [];
            }
            $result = $gateway->process_payment(42);

            if ($mode === 'veto') {
                remove_all_filters('twoinc_payment_validation_error');
            }

            TinyAssert::true(is_array($result), $description . ': returned no array');
            TinyAssert::same('failure', $result['result'] ?? null, $description . ': not a failure result');
            TinyAssert::true(
                is_string($result['message'] ?? null)
                    && strpos($result['message'], $expected_message) !== false,
                $description . ': message was "' . ($result['message'] ?? '') . '"'
            );
        }

        $_POST = [];
    }

    /**
     * Given a company captured on either address role; When the order is
     * created; Then the invoice role wins and the delivery role is only the
     * fallback (TWO-40) — the resolution a Blocks checkout relies on entirely,
     * handing over both roles' carriers and resolving none of them itself.
     */
    private static function testOrderCreationResolvesTheCompanyAcrossBothAddressRoles(): void
    {
        $invoice = ['company_id' => '923456789', 'company_name' => 'Invoice Holdings AS'];
        $delivery = ['shipping_company_id' => '912345678', 'shipping_company' => 'Delivery Depot AS'];

        $cases = [
            [$invoice, '923456789', 'Invoice Holdings AS', 'the invoice role alone'],
            [$delivery, '912345678', 'Delivery Depot AS', 'the delivery role alone'],
            [array_merge($invoice, $delivery), '923456789', 'Invoice Holdings AS', 'both roles captured'],
            // Refused before any meta is written: no number may go out under a manual name.
            [['billing_company' => 'Typed By Hand AS', 'company_manual_entry' => '1'] + $delivery, null, null, 'billing in manual entry'],
            [['billing_company' => 'Delivery Depot AS'] + $delivery, '912345678', 'Delivery Depot AS', 'billing mirroring the delivery address'],
        ];

        foreach ($cases as $case) {
            list($post, $expected_id, $expected_name, $description) = $case;

            $order = new class extends StubOrder {
                public $saved_meta = [];

                public function update_meta_data($key, $value)
                {
                    $this->saved_meta[$key] = $value;
                }

                public function save()
                {
                }

                public function set_billing_country($value)
                {
                }

                public function set_billing_company($value)
                {
                }

                public function set_billing_phone($value)
                {
                }
            };
            $order->payment_method = WC_Twoinc_Brand::get('gateway_id');

            $GLOBALS['__twoinc_test_wc_orders'] = [42 => $order];
            $GLOBALS['__twoinc_test_notices'] = [];
            $GLOBALS['__twoinc_test_logs'] = [];
            WC()->session = new StubSession();
            $_POST = $post + [WC_Twoinc::TERMS_CONSENT_FIELD => '1'];

            $gateway = self::buyerCountryGateway(null);
            // The company meta is written before the order request, so a
            // refused transport is enough to read the resolution back.
            $gateway->response = new WP_Error('http', 'down');
            $gateway->process_payment(42);

            TinyAssert::same($expected_id, $order->saved_meta['company_id'] ?? null, $description . ': wrong company');
            TinyAssert::same($expected_name, $order->saved_meta['company_name'] ?? null, $description . ': wrong name');
        }

        $_POST = [];
    }

    private static function testOrderCreationRefusesAnUnsupportedBuyerCountry(): void
    {
        // The allowlist can tighten between render and submit, so the submit
        // path judges again rather than trusting the render.
        $cases = [
            [['NL'], 'DE', 'NO', 'posted country off the allowlist'],
            [['NL'], '', 'DE', 'order country off the allowlist'],
            [['NL'], '', '', 'restricted merchant with no country to judge'],
            [[], 'NL', 'NL', 'allowlist of no countries'],
        ];

        foreach ($cases as $case) {
            list($allowlist, $posted_country, $order_country, $description) = $case;
            $order = new class extends StubOrder {
                public $country = '';

                public function get_payment_method()
                {
                    return WC_Twoinc_Brand::get('gateway_id');
                }

                public function get_billing_country()
                {
                    return $this->country;
                }

                public function get_shipping_country()
                {
                    return '';
                }
            };
            $order->country = $order_country;
            $GLOBALS['__twoinc_test_wc_orders'] = [42 => $order];
            $GLOBALS['__twoinc_test_logs'] = [];
            $GLOBALS['__twoinc_test_notices'] = [];
            $_POST = [WC_Twoinc::TERMS_CONSENT_FIELD => '1', 'company_id' => '923456789', 'billing_country' => $posted_country];

            // A fresh record clock, so the only call left is the order create the gate must refuse.
            $GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on')] = time();

            $gateway = self::buyerCountryGateway($allowlist);
            $gateway->process_payment(42);

            TinyAssert::same([], $gateway->calls, $description . ': reached the API');
            TinyAssert::same(
                ['Invoice purchase with Two is not available for this order.'],
                array_column($GLOBALS['__twoinc_test_notices'], 'message'),
                $description . ': buyer was not told'
            );
            self::assertLogged('warning', 'is not supported at order creation (merchant mid');
        }

        $_POST = [];
    }

    private static function testOrderIntentRefusesAnUnsupportedBuyerCountry(): void
    {
        $cases = [
            [['NL'], 'DE', 'buyer country off the allowlist'],
            [['NL'], '', 'intent body carried no buyer country'],
            [[], 'NL', 'allowlist of no countries'],
        ];

        foreach ($cases as $case) {
            list($allowlist, $country, $description) = $case;
            $GLOBALS['__twoinc_test_transients'] = [];
            $GLOBALS['__twoinc_test_logs'] = [];
            $gateway = self::buyerCountryGateway($allowlist);
            $_POST = ['intent' => json_encode([
                'gross_amount' => '100',
                'buyer' => ['company' => $country === '' ? [] : ['country_prefix' => $country]],
            ])];

            $response = self::runProxyHandler($gateway, 'ajax_order_intent');

            TinyAssert::same(false, $response['success'] ?? null, $description . ': the intent was relayed');
            TinyAssert::same([], $gateway->calls, $description . ': reached the API');
            self::assertLogged('warning', 'is not supported at order intent (merchant mid');
        }

        $GLOBALS['__twoinc_test_transients'] = [];
        $gateway = self::buyerCountryGateway(['NL']);
        $_POST = ['intent' => json_encode(['buyer' => ['company' => ['country_prefix' => 'nl']]])];
        self::runProxyHandler($gateway, 'ajax_order_intent');
        TinyAssert::same(['/v1/order_intent'], $gateway->calls, 'a supported buyer country must still reach the API');

        $_POST = [];
    }

    private static function testOrderCreationRefusesADeclinedOrderIntent(): void
    {
        // TWO-25657: the browser's block is not enforcement — the submit path judges again.
        $cases = [
            [[], '923456789', false, 'no intent verdict for the submitted company'],
            [['923456789' => true], '923456789', false, 'the intent approved this company'],
            [['923456789' => false], '923456789', true, 'the intent declined this company'],
            [['923456789' => false], '999888777', false, 'a company other than the declined one'],
            [['923 456 789' => false], '923456789', true, 'the declined number as the browser formatted it'],
        ];

        foreach ($cases as $case) {
            list($verdicts, $posted_company_id, $refused, $description) = $case;

            // Verdicts outlive the session object (TWO-27353): each case starts clean.
            self::clearIntentVerdicts();
            WC()->session = new StubSession();
            foreach ($verdicts as $company_id => $approved) {
                WC_Twoinc::record_order_intent_verdict((string) $company_id, $approved);
            }

            list($proceeded, $notices, $calls) = self::submitOrderFor($posted_company_id);
            if ($refused) {
                TinyAssert::same([], $calls, $description . ': reached the API');
                TinyAssert::true(!$proceeded, $description . ': order building started anyway');
                TinyAssert::same(
                    ['Invoice purchase with Two is not available for this order.'],
                    $notices,
                    $description . ': buyer was not told'
                );
            } else {
                TinyAssert::true($proceeded, $description . ': order building never started');
                TinyAssert::same([], $notices, $description . ': buyer was refused');
            }
        }

        WC()->session = null;
        $_POST = [];
    }

    /** Submits an order for the company: [order building started, the buyer's notices, the API calls made]. */
    private static function submitOrderFor(string $company_id): array
    {
        $order = new class extends StubOrder {
            public function get_payment_method()
            {
                return WC_Twoinc_Brand::get('gateway_id');
            }

            public function update_meta_data($key, $value)
            {
                throw new DomainException('order building started');
            }
        };
        $GLOBALS['__twoinc_test_wc_orders'] = [42 => $order];
        $GLOBALS['__twoinc_test_notices'] = [];
        $_POST = [WC_Twoinc::TERMS_CONSENT_FIELD => '1', 'company_id' => $company_id, 'billing_country' => 'NO'];

        $gateway = self::buyerCountryGateway(null);
        $proceeded = false;
        try {
            $gateway->process_payment(42);
        } catch (DomainException $e) {
            $proceeded = true;
        }
        return [$proceeded, array_column($GLOBALS['__twoinc_test_notices'], 'message'), $gateway->calls];
    }

    /**
     * TWO-27353: a verdict follows the buyer, as it did in the session: through a change to the cart's totals,
     * and onto the account a guest logs in to or creates at checkout, which WooCommerce switches the session to.
     */
    private static function testOrderIntentVerdictFollowsTheBuyer(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/tillit-payment-gateway.php');
        $registrations = [
            'woocommerce_guest_session_to_user_id' => [['WC_Twoinc', 'carry_guest_state'], 2, "add_action('woocommerce_guest_session_to_user_id', ['WC_Twoinc', 'carry_guest_state'], 10, 2);"],
            'woocommerce_created_customer' => [['WC_Twoinc', 'carry_session_guest_state_to'], 1, "add_action('woocommerce_created_customer', ['WC_Twoinc', 'carry_session_guest_state_to']);"],
            'wp_login' => [['WC_Twoinc', 'carry_session_guest_state_to'], 2, "add_action('wp_login', ['WC_Twoinc', 'carry_session_guest_state_to'], 10, 2);"],
        ];
        foreach ($registrations as $hook => [$callback, $accepted_args, $line]) {
            add_action($hook, $callback, 10, $accepted_args);
        }

        $cart = new class {
            public $hash = 'before';

            public function get_cart_hash()
            {
                return $this->hash;
            }
        };
        $declined = '923456789';
        $other = '999888777';
        $as = static function (string $customer_id): void {
            $GLOBALS['__twoinc_test_session_customer'] = $customer_id;
        };
        // WooCommerce 7.6 to 8.7 fires only the first; 8.8 and later fire it, then the second once the session holds the user id.
        $create_account = static function (): void {
            do_action('woocommerce_created_customer', 7, [], false);
        };
        $switch_session = static function () use ($as): void {
            $as('7');
            do_action('woocommerce_guest_session_to_user_id', 't_guest', '7');
        };
        // [account 7's verdicts before checkout, session that ran the intent, its verdict for the declined company,
        //  what happens after the intent, verdicts at order creation, why]
        $cases = [
            [[], 't_guest', false, static function () use ($cart): void {
                $cart->hash = 'after';
            }, [$declined => false], 'a shipping, coupon or fee change after the intent'],
            [[], 't_guest', false, static function () use ($as, $create_account): void {
                $create_account();
                $as('7');
            }, [$declined => false], 'an account created at checkout on WooCommerce before 8.8'],
            [[], 't_guest', false, $switch_session, [$declined => false], 'a guest session switched to the user id'],
            [[], 't_guest', false, static function () use ($as): void {
                // The login form's request still holds the guest id; the next one holds the user id.
                do_action('wp_login', 'buyer', (object) ['ID' => 7]);
                $as('7');
            }, [$declined => false], 'a guest logging in at checkout on WooCommerce before 8.8'],
            [[$other => true], 't_guest', false, static function () use ($create_account, $switch_session): void {
                $create_account();
                $switch_session();
            }, [$declined => false, $other => true], 'an account holding a verdict for another company, on WooCommerce 8.8 and later'],
            [[$declined => true], 't_guest', false, $switch_session, [$declined => false], 'an account that approved the company the guest was declined for'],
            // WooCommerce migrates only a guest session; another account's verdicts are not this one's.
            [[$declined => false], '5', true, static function () use ($as, $create_account): void {
                do_action('wp_login', 'buyer', (object) ['ID' => 7]);
                $create_account();
                do_action('woocommerce_guest_session_to_user_id', '5', '7');
                $as('7');
            }, [$declined => false], 'a signed-in user logging in to, or creating, another account'],
        ];

        foreach ($cases as [$account_verdicts, $intent_by, $intent_approved, $after_intent, $expected, $description]) {
            self::clearIntentVerdicts();
            WC()->session = new StubSession();
            WC()->cart = $cart;
            $cart->hash = 'before';
            $as('7');
            foreach ($account_verdicts as $company_id => $approved) {
                WC_Twoinc::record_order_intent_verdict((string) $company_id, $approved);
            }
            $as($intent_by);
            WC_Twoinc::record_order_intent_verdict($declined, $intent_approved);

            $after_intent();

            foreach ($expected as $company_id => $approved) {
                TinyAssert::same($approved, WC_Twoinc::get_order_intent_verdict((string) $company_id), "$description: the verdict for $company_id");
            }
            list($proceeded, $notices) = self::submitOrderFor($declined);
            TinyAssert::true(!$proceeded, "$description: the declined company's order went ahead");
            TinyAssert::same(['Invoice purchase with Two is not available for this order.'], $notices, "$description: the buyer was not told");
        }

        foreach ($registrations as $hook => [$callback, $accepted_args, $line]) {
            unset($GLOBALS['__twoinc_test_filters'][$hook]);
            TinyAssert::true(strpos($source, $line) !== false, "the plugin does not carry verdicts on $hook");
        }
        unset($GLOBALS['__twoinc_test_session_customer']);
        WC()->session = null;
        WC()->cart = null;
        self::clearIntentVerdicts();
        $_POST = [];
    }

    private static function clearIntentVerdicts(): void
    {
        $prefix = WC_Twoinc_Brand::prefixed_name('intent_verdicts_');
        foreach (array_keys($GLOBALS['__twoinc_test_options'] ?? []) as $name) {
            if (strpos((string) $name, $prefix) === 0) {
                unset($GLOBALS['__twoinc_test_options'][$name]);
            }
        }
    }

    /** TWO-27353: a verdict lasts as long as a guest session, then reads as no answer. */
    private static function testAnExpiredOrderIntentVerdictIsNoAnswer(): void
    {
        WC()->session = new StubSession();
        // [seconds from now the row expires, the verdict read, why]
        $cases = [
            [60, false, 'a row within its lifetime'],
            [0, null, 'a row expiring now'],
            [-60, null, 'an expired row'],
            [null, null, 'a row with no expiry'],
        ];
        foreach ($cases as [$expires_in, $expected, $description]) {
            self::clearIntentVerdicts();
            WC_Twoinc::record_order_intent_verdict('923456789', false);
            $name = WC_Twoinc_Brand::prefixed_name('intent_verdicts_') . md5(WC()->session->get_customer_id());
            $row = explode('|', (string) ($GLOBALS['__twoinc_test_options'][$name] ?? ''), 2);
            TinyAssert::same(['923456789' => false], json_decode($row[1] ?? '', true), "$description: the row was not written where expected");
            $GLOBALS['__twoinc_test_options'][$name] = ($expires_in === null ? '' : time() + $expires_in) . '|' . $row[1];
            TinyAssert::same($expected, WC_Twoinc::get_order_intent_verdict('923456789'), $description);
        }
        self::clearIntentVerdicts();
        WC()->session = null;
    }

    /** TWO-27353: WooCommerce's session cleanup deletes expired verdict rows and nothing else; uninstall deletes the rest. */
    private static function testExpiredOrderIntentVerdictsAreDeletedWithGuestSessions(): void
    {
        $line = "add_action('woocommerce_cleanup_sessions', ['WC_Twoinc_Intent_Verdicts', 'delete_expired']);";
        TinyAssert::true(
            strpos((string) file_get_contents(dirname(__DIR__, 2) . '/tillit-payment-gateway.php'), $line) !== false,
            'expired verdicts are not deleted on the session cleanup'
        );
        $uninstall = (string) file_get_contents(dirname(__DIR__, 2) . '/uninstall.php');
        $deletes = strpos($uninstall, 'WC_Twoinc_Intent_Verdicts::delete_all();');
        TinyAssert::true(
            $deletes !== false && $deletes < (int) strpos($uninstall, "if (!class_exists('WC_Payment_Gateway'))"),
            'uninstall does not delete the verdicts, or not when WooCommerce has gone'
        );
        $prefix = WC_Twoinc_Brand::prefixed_name('intent_verdicts_');
        $expired = (time() - 1) . '|{"923456789":false}';
        $live = (time() + 60) . '|{"923456789":false}';
        // [option name, value, kept by the cleanup, kept by uninstall, why]
        $rows = [
            [$prefix . 'expired', $expired, false, false, 'an expired verdict row'],
            [$prefix . 'live', $live, true, false, 'a verdict row within its lifetime'],
            [$prefix . 'corrupt', 'not a row', false, false, 'a verdict row that is not one'],
            [WC_Twoinc_Brand::prefixed_name('other'), $expired, true, true, 'an expired-looking row of another name'],
        ];
        $GLOBALS['__twoinc_test_options'] = array_column($rows, 1, 0);

        add_action('woocommerce_cleanup_sessions', ['WC_Twoinc_Intent_Verdicts', 'delete_expired']);
        // As WordPress calls a callback for an action fired without arguments.
        do_action('woocommerce_cleanup_sessions', '');
        unset($GLOBALS['__twoinc_test_filters']['woocommerce_cleanup_sessions']);
        foreach ($rows as [$name, , $kept, , $description]) {
            TinyAssert::same($kept, array_key_exists($name, $GLOBALS['__twoinc_test_options']), "cleanup: $description");
        }

        $GLOBALS['__twoinc_test_options'] = array_column($rows, 1, 0);
        WC_Twoinc_Intent_Verdicts::delete_all();
        foreach ($rows as [$name, , , $kept, $description]) {
            TinyAssert::same($kept, array_key_exists($name, $GLOBALS['__twoinc_test_options']), "uninstall: $description");
        }
        $GLOBALS['__twoinc_test_options'] = [];
    }

    private static function testOrderIntentRecordsItsVerdictForOrderCreation(): void
    {
        $cases = [
            ['{"approved":true}', true, 'an approval'],
            ['{"approved":false}', false, 'a decline'],
            ['{}', null, 'a body carrying no verdict'],
            ['not json', null, 'an unparseable body'],
        ];

        foreach ($cases as $case) {
            list($body, $expected, $description) = $case;

            $GLOBALS['__twoinc_test_transients'] = [];
            self::clearIntentVerdicts();
            WC()->session = new StubSession();
            $gateway = self::intentVerdictGateway($body);
            $_POST = ['intent' => json_encode([
                'buyer' => ['company' => ['country_prefix' => 'NO', 'organization_number' => '923456789']],
            ])];

            $session = WC()->session;
            add_action('shutdown', [$session, 'save_data'], 20);

            self::runProxyHandler($gateway, 'ajax_order_intent');

            TinyAssert::same(
                $expected,
                WC_Twoinc::get_order_intent_verdict('923456789'),
                $description . ': was not banked as expected'
            );
            // TWO-27353: the intent never saves the session, so it cannot overlap a checkout request's.
            TinyAssert::same(
                [],
                array_filter($GLOBALS['__twoinc_test_filters']['shutdown'] ?? [], static function ($entry) use ($session) {
                    return $entry['cb'] === [$session, 'save_data'];
                }),
                $description . ': the session would still be saved'
            );
            TinyAssert::same(null, $session->get('twoinc_order_intent_verdicts'), $description . ': banked in the session');
        }

        WC()->session = null;
        $GLOBALS['__twoinc_test_transients'] = [];
        self::clearIntentVerdicts();
        $_POST = [];
    }

    private static function intentVerdictGateway(string $body)
    {
        return new class ($body) extends WC_Twoinc {
            public $calls = [];
            private $body;

            public function __construct($body)
            {
                $this->body = $body;
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_merchant_id()
            {
                return 'mid';
            }

            public function get_merchant_available_terms(): array
            {
                return [30];
            }

            public function get_option($key, $empty_value = null)
            {
                if ($key === 'payment_terms_days') {
                    return [30];
                }
                return $key === 'api_key' ? 'key' : ($empty_value ?? '');
            }

            public function get_supported_buyer_countries()
            {
                return null;
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                $this->calls[] = $endpoint;
                return ['response' => ['code' => 200], 'body' => $this->body];
            }
        };
    }

    private static function testAvailabilityGateSkipsMinimumsOnEmptyCart(): void
    {
        // No live basket to judge (e.g. a cartless REST context): the
        // minimums must not hide the gateway on a zero-value cart — the
        // API still enforces them at order creation.
        self::useTestbrand();
        WC()->cart = new StubCart(0.0, 0.0, true);
        WC()->customer = new StubCustomer('NL');
        $GLOBALS['__twoinc_test_currency'] = 'EUR';

        $gateways = ['woocommerce-gateway-testbrand' => 'gw'];
        $result = self::gateway(self::EUR_250_NET)->apply_brand_availability_gate($gateways);

        TinyAssert::same('gw', $result['woocommerce-gateway-testbrand']);
    }

    /**
     * A placed order leaves the buyer nothing left to decide, and a
     * refusal is a credit or fraud verdict a retry must not reopen — so the
     * method is not offered on the pay-for-order page at all. Never in the
     * merchant's own admin, where an order is being composed rather than paid.
     */
    private static function testGatewayIsWithheldOnThePayForOrderPage(): void
    {
        self::useTestbrand();
        $GLOBALS['__twoinc_test_currency'] = 'EUR';

        try {
            foreach (
                [
                    [true, false, false, 'the pay-for-order page is not offered the method'],
                    [false, false, true, 'the checkout page is unaffected'],
                    [true, true, true, 'a merchant composing the order in wp-admin is unaffected'],
                ] as [$is_order_pay, $is_admin, $expected_offered, $description]
            ) {
                WC()->cart = new StubCart(1000.0);
                WC()->customer = new StubCustomer('NL');
                $GLOBALS['__twoinc_test_is_order_pay'] = $is_order_pay;
                $GLOBALS['__twoinc_test_is_admin'] = $is_admin;

                $result = self::gateway(self::EUR_250_NET)
                    ->apply_brand_availability_gate(['woocommerce-gateway-testbrand' => 'gw']);

                TinyAssert::same(
                    $expected_offered,
                    isset($result['woocommerce-gateway-testbrand']),
                    $description
                );
            }
        } finally {
            unset($GLOBALS['__twoinc_test_is_order_pay'], $GLOBALS['__twoinc_test_is_admin']);
        }
    }

    private static function testMerchantMinimumRaisesTheBar(): void
    {
        // No platform gate (Two brand): the merchant minimum gates alone
        WC()->customer = new StubCustomer('NO');
        $GLOBALS['__twoinc_test_currency'] = 'EUR';
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_option($key, $empty_value = null)
            {
                return $key === 'merchant_minimum_order' ? '500' : '';
            }
        };

        $gateways = ['woocommerce-gateway-tillit' => 'gw'];
        WC()->cart = new StubCart(499.0);
        $result = $gateway->apply_brand_availability_gate($gateways);
        TinyAssert::true(!isset($result['woocommerce-gateway-tillit']));

        // Gross basis by default for a standalone merchant minimum
        WC()->cart = new StubCart(500.0, 100.0);
        $result = $gateway->apply_brand_availability_gate($gateways);
        TinyAssert::same('gw', $result['woocommerce-gateway-tillit']);
    }

    private static function testMerchantMinimumValidationRejectsValuesAtOrBelowPlatformMinimum(): void
    {
        self::useTestbrand();
        $gateway = self::gateway(self::EUR_250_NET);

        $threw = false;
        try {
            $gateway->validate_merchant_minimum_order_field('merchant_minimum_order', '250');
        } catch (Exception $e) {
            $threw = true;
        }
        TinyAssert::true($threw, 'A value equal to the platform minimum must be rejected');

        TinyAssert::same('251', $gateway->validate_merchant_minimum_order_field('merchant_minimum_order', '251'));
        TinyAssert::same('', $gateway->validate_merchant_minimum_order_field('merchant_minimum_order', ''));
    }

    private static function testMerchantMinimumValidationSkipsFloorCheckAcrossCurrencies(): void
    {
        // Store currency GBP vs platform minimum in EUR: WooCommerce has
        // no FX source (until TWO-24776), so the floor comparison is
        // skipped on save — the gate enforces both minima independently.
        self::useTestbrand();
        $GLOBALS['__twoinc_test_store_currency'] = 'GBP';
        try {
            TinyAssert::same(
                '10',
                self::gateway(self::EUR_250_NET)->validate_merchant_minimum_order_field('merchant_minimum_order', '10')
            );
        } finally {
            unset($GLOBALS['__twoinc_test_store_currency']);
        }
    }

    private static function testConfirmationPageDetectionFollowsBrandPrefix(): void
    {
        // The read side is the half that strands in-flight orders if it
        // drifts from the write side: both must derive from meta_prefix.
        self::useTestbrand();
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
            }
        };
        $is_confirmation_page = new ReflectionMethod(WC_Twoinc::class, 'is_confirmation_page');
        $is_confirmation_page->setAccessible(true);

        $_REQUEST = [
            'order_id' => '42',
            'testbrand_order_reference' => 'ref',
            'testbrand_csrf_token' => 'token',
        ];
        TinyAssert::true($is_confirmation_page->invoke($gateway));

        // Params under another brand's prefix must NOT be detected
        $_REQUEST = [
            'order_id' => '42',
            'twoinc_order_reference' => 'ref',
            'twoinc_csrf_token' => 'token',
        ];
        TinyAssert::same(false, $is_confirmation_page->invoke($gateway));
        $_REQUEST = [];
    }

    /**
     * PR #519 deploy-timing compat: an order confirmed before the
     * nonce->csrf_token rename has its callback URL already stored upstream
     * carrying the OLD `<prefix>_nonce` param. The verify action itself
     * (`confirm_<order_id>`) never changed, so a callback bearing either
     * param name — with a token minted for that action — must still confirm;
     * one bearing neither param must not.
     */
    private static function testConfirmationCsrfTokenAcceptsOldAndNewParamName(): void
    {
        self::useTestbrand();

        $order = new StubOrder();
        $order->payment_method = WC_Twoinc_Brand::get('gateway_id');
        $order->meta[WC_Twoinc_Brand::meta_key('order_reference')] = 'ref123';
        $GLOBALS['__twoinc_test_wc_orders'] = [42 => $order];

        $process_confirmation = new ReflectionMethod(WC_Twoinc::class, 'process_confirmation');
        $process_confirmation->setAccessible(true);

        $valid_token = wp_create_nonce(WC_Twoinc_Brand::prefixed_name('confirm_42'));
        $base_request = ['order_id' => '42', 'testbrand_order_reference' => 'ref123'];

        // A fresh gateway per call: process_confirmation latches
        // twoinc_process_confirmation_called after its first run and no-ops
        // on any subsequent call against the same instance.
        $run = function () use ($process_confirmation) {
            try {
                $process_confirmation->invoke(self::gateway());
                return null;
            } catch (RuntimeException $e) {
                return $e->getMessage();
            }
        };

        // New param + a token minted for the (unchanged) confirm_<id> action:
        // passes the auth check and reaches the next failure (no Two order id
        // on the stub order) — proof the token itself verified.
        $_REQUEST = $base_request + ['testbrand_csrf_token' => $valid_token];
        TinyAssert::true(strpos($run(), 'Unable to retrieve') !== false, 'new param must authenticate');

        // Old param name, same token: an order confirmed before the rename
        // deployed carries this shape and must keep working.
        $_REQUEST = $base_request + ['testbrand_nonce' => $valid_token];
        TinyAssert::true(strpos($run(), 'Unable to retrieve') !== false, 'old param must still authenticate');

        // Old param present but the token doesn't match the action: rejected.
        $_REQUEST = $base_request + ['testbrand_nonce' => 'bogus'];
        TinyAssert::true(strpos($run(), 'security code is not valid') !== false, 'a wrong token must still fail');

        // Neither param present: not recognised as a confirmation request at all.
        $_REQUEST = $base_request;
        TinyAssert::same(null, $run(), 'no token param at all must not be treated as a confirmation callback');

        $_REQUEST = [];
        unset($GLOBALS['__twoinc_test_wc_orders']);
    }

    private static function testBrandFileReturningNonArrayFallsBackToDefaults(): void
    {
        add_filter('twoinc_brand_file', static function ($file) {
            return __DIR__ . '/fixtures/nonarray.php';
        });

        // The (array) cast turns a scalar into a numeric-keyed array that
        // merges harmlessly; all named keys keep their Two defaults.
        TinyAssert::same('Two', WC_Twoinc_Brand::get('product_name'));
        TinyAssert::same('woocommerce-gateway-tillit', WC_Twoinc_Brand::get('gateway_id'));
    }

    /**
     * Gateway fake with configurable options for the payment-terms logic
     * (the real gateway constructor needs a WooCommerce install). The
     * merchant's backend `available_terms` set is injectable; the default
     * mirrors a typical resolved merchant record (TWO-24812).
     */
    private static function termsGateway(
        array $options,
        array $merchant_terms = [14, 30, 60, 90],
        ?int $merchant_default = null
    ): WC_Payment_Gateway {
        return new class ($options, $merchant_terms, $merchant_default) extends WC_Payment_Gateway {
            private $options;
            private $merchant_terms;
            private $merchant_default;

            public function __construct($options, $merchant_terms, $merchant_default)
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
                $this->options = $options;
                $this->merchant_terms = $merchant_terms;
                $this->merchant_default = $merchant_default;
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function get_merchant_available_terms(): array
            {
                return $this->merchant_terms;
            }

            public function get_merchant_default_term(): ?int
            {
                return $this->merchant_default;
            }
        };
    }

    private static function testPaymentTermsResolveBackendIntersectAdminSubset(): void
    {
        $cases = [
            [[], [14, 30, 60, 90], [], 'no admin subset and no custom term offers nothing'],
            [['payment_terms_days' => ['60', '30', '7']], [14, 30, 60, 90], [30, 60], 'the admin subset narrows within the backend set, entries outside it drop'],
            [['payment_terms_days' => ['30', '60']], [30], [30], 'a term the backend withdrew drops out of a stale admin subset (TWO-24812)'],
            [['payment_terms_days' => ['30', '60']], [], [], 'an unresolved backend set offers no presets'],
            [['payment_terms_days' => ['30'], 'payment_terms_custom_days' => '45'], [14, 30, 45, 60, 90], [30, 45], 'an offered custom term is offered alongside the presets'],
            [['payment_terms_days' => ['30'], 'payment_terms_custom_days' => '45'], [14, 30, 60, 90], [30], 'a custom term the backend does not offer drops out'],
            [['payment_terms_custom_days' => '45'], [14, 30, 45, 60, 90], [45], 'an offered custom term alone still offers a term'],
            [['payment_terms_custom_days' => '45'], [], [45], 'an unresolved backend set refuses nothing, so a stored custom term stands'],
            [['payment_terms_custom_days' => '007'], [7, 14], [7], 'leading zeros denote the same term'],
            [['payment_terms_custom_days' => '0'], [14], [], 'a zero is not a term'],
            [['payment_terms_custom_days' => '30.0'], [14, 30], [], 'a stored value that is not a number of days offers nothing'],
        ];

        foreach ($cases as [$options, $merchant_terms, $expected, $description]) {
            $gateway = self::termsGateway($options, $merchant_terms);
            TinyAssert::same($expected, WC_Twoinc_Payment_Terms::get_available_terms($gateway), $description);
            TinyAssert::same(count($expected) > 0, WC_Twoinc_Payment_Terms::is_enabled($gateway), $description . ' (is_enabled)');
        }
    }

    private static function testMerchantAvailableTermsFetchNormalisesCachesAndServesStale(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public $options = ['api_key' => 'key'];
            public $responses = [];
            public $calls = 0;
            // Runs while the request is "in flight": what another request does concurrently.
            public $on_request = null;

            public function __construct()
            {
            }

            public function get_merchant_id()
            {
                return 'mid';
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function update_option($key, $value = '')
            {
                $this->options[$key] = $value;
                return true;
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                $this->calls++;
                if ($this->on_request) {
                    ($this->on_request)();
                }
                return array_shift($this->responses);
            }
        };
        $stamp = WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on');
        $attempted = WC_Twoinc_Brand::prefixed_name('merchant_record_attempted_on');
        $terms_option = WC_Twoinc_Brand::prefixed_name('merchant_available_terms');
        // A request boundary with the clock $age seconds old (null: absent) and no recent attempt.
        $next_request = static function ($age = null) use ($stamp, $attempted) {
            if ($age === null) {
                unset($GLOBALS['__twoinc_test_options'][$stamp]);
            } else {
                $GLOBALS['__twoinc_test_options'][$stamp] = time() - $age;
            }
            unset($GLOBALS['__twoinc_test_options'][$attempted]);
            WC_Twoinc::reset_merchant_record_memo();
            WC_Twoinc_FX::reset_request_cache();
        };

        // A cold cache is a refresh trigger: the first read after an install or a cache clear pays one fetch.
        unset($GLOBALS['__twoinc_test_options'][$terms_option]);
        $next_request();
        $gateway->responses[] = ['response' => ['code' => 200], 'body' => json_encode(['available_terms' => [30]])];
        TinyAssert::same([30], $gateway->get_merchant_available_terms());
        TinyAssert::same(1, $gateway->calls);

        // Normalisation of a successful response's list
        $normalisation = [
            [[60, 30, 30, 0, -5, 90, [7], true, null], [30, 60, 90], 'ints deduped, sorted, non-positive and non-numeric dropped'],
            [[], [], 'an explicit empty list means nothing is offerable'],
            [['45'], [45], 'numeric strings accepted'],
        ];
        foreach ($normalisation as $case) {
            list($response_terms, $expected, $description) = $case;
            $next_request();
            $gateway->responses[] = ['response' => ['code' => 200], 'body' => json_encode(['available_terms' => $response_terms])];
            TinyAssert::same($expected, $gateway->get_merchant_available_terms(), $description);
        }

        // Restore a known list, then assert what does and does not refetch
        $next_request();
        $gateway->responses[] = ['response' => ['code' => 200], 'body' => json_encode(['available_terms' => [30, 60, 90]])];
        TinyAssert::same([30, 60, 90], $gateway->get_merchant_available_terms());
        $gateway->calls = 0;

        // Serving from cache, and the backstop clock
        $backstop = [
            [0, 0, 'a fresh stamp serves the cached list'],
            [WC_Twoinc::MERCHANT_RECORD_TTL - 1, 0, 'just inside the backstop still serves cache'],
            [WC_Twoinc::MERCHANT_RECORD_TTL + 1, 1, 'past the backstop refetches'],
        ];
        foreach ($backstop as $case) {
            list($age, $expected_calls, $description) = $case;
            $next_request($age);
            $gateway->calls = 0;
            // Queued only where a fetch is expected, so nothing leaks into a later assertion.
            $gateway->responses = $expected_calls === 0
                ? []
                : [['response' => ['code' => 200], 'body' => json_encode(['available_terms' => [30, 60, 90]])]];
            TinyAssert::same([30, 60, 90], $gateway->get_merchant_available_terms(), $description);
            TinyAssert::same($expected_calls, $gateway->calls, $description);
        }

        // A refresh that cannot land its answer keeps the last-known list
        $degrade = [
            [new WP_Error('http_request_failed', 'down'), 'a transport failure serves the last-known list'],
            [['response' => ['code' => 200], 'body' => json_encode(['due_in_days' => 14])], 'a record without the field serves the last-known list'],
        ];
        foreach ($degrade as $case) {
            list($response, $description) = $case;
            $next_request();
            $gateway->responses = [$response];
            TinyAssert::same([30, 60, 90], $gateway->get_merchant_available_terms(), $description);
        }

        // The clock is written only by a success, so a failure leaves it as found.
        $expired = time() - 2 * WC_Twoinc::MERCHANT_RECORD_TTL;
        $failure_leaves_clock = [
            [$expired, false, 'a read-path failure leaves an expired clock where it was'],
            [null, false, 'a read-path failure leaves an absent clock absent'],
            [$expired, true, 'a forced failure leaves the clock where it was'],
        ];
        foreach ($failure_leaves_clock as $case) {
            list($clock, $force, $description) = $case;
            $next_request();
            if ($clock !== null) {
                $GLOBALS['__twoinc_test_options'][$stamp] = $clock;
            }
            $gateway->responses = [new WP_Error('http_request_failed', 'down')];

            if ($force) {
                TinyAssert::same(false, $gateway->refresh_merchant_record_caches(true), $description);
            } else {
                TinyAssert::same([30, 60, 90], $gateway->get_merchant_available_terms(), $description);
            }

            TinyAssert::same($clock, $GLOBALS['__twoinc_test_options'][$stamp] ?? null, $description);
            TinyAssert::true(
                (int) ($GLOBALS['__twoinc_test_options'][$attempted] ?? 0) >= time() - 5,
                $description . ': the attempt must be recorded'
            );
        }

        // A write that dies between the stores must not leave a fresh clock over a half-written record.
        $next_request();
        $GLOBALS['__twoinc_test_options'][$stamp] = $expired;
        $GLOBALS['__twoinc_test_option_write_fails'] = [WC_Twoinc_Brand::prefixed_name('platform_minimum_order')];
        $gateway->responses = [['response' => ['code' => 200], 'body' => json_encode(['available_terms' => [30, 60, 90], 'due_in_days' => 21])]];
        $died = false;
        try {
            $gateway->refresh_merchant_record_caches();
        } catch (RuntimeException $e) {
            $died = true;
        }
        unset($GLOBALS['__twoinc_test_option_write_fails']);
        TinyAssert::true($died, 'the fixture must die mid-write');
        TinyAssert::same(21, (int) $GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_due_in_days')], 'the stores before the death landed');
        TinyAssert::same($expired, $GLOBALS['__twoinc_test_options'][$stamp], 'a half-written record must not anchor the clock');

        // A read path whose fetch fails must not undo a refresh that succeeded concurrently.
        $next_request(WC_Twoinc::MERCHANT_RECORD_TTL + 1);
        $concurrent_success = time() - 1;
        $gateway->on_request = static function () use ($stamp, $concurrent_success) {
            $GLOBALS['__twoinc_test_options'][$stamp] = $concurrent_success;
        };
        $gateway->responses = [new WP_Error('http_request_failed', 'down')];
        TinyAssert::same([30, 60, 90], $gateway->get_merchant_available_terms());
        $gateway->on_request = null;
        TinyAssert::same(
            $concurrent_success,
            $GLOBALS['__twoinc_test_options'][$stamp],
            'a failed fetch must not overwrite a concurrent successful refresh'
        );

        // Outage: consecutive requests with the last attempt $age seconds ago retry per interval, not per backstop.
        $outage = [
            [null, 1, 'the first request of an outage fetches'],
            [0, 0, 'a request inside the attempt interval must not fetch'],
            [WC_Twoinc::MERCHANT_RECORD_ATTEMPT_INTERVAL - 1, 0, 'just inside the attempt interval still must not fetch'],
            [WC_Twoinc::MERCHANT_RECORD_ATTEMPT_INTERVAL + 1, 1, 'a request after the interval retries, rather than waiting out the backstop'],
        ];
        foreach ($outage as $case) {
            list($age, $expected_calls, $description) = $case;
            $next_request(WC_Twoinc::MERCHANT_RECORD_TTL + 1);
            if ($age !== null) {
                $GLOBALS['__twoinc_test_options'][$attempted] = time() - $age;
            }
            $gateway->calls = 0;
            $gateway->responses = [new WP_Error('http_request_failed', 'down')];
            TinyAssert::same([30, 60, 90], $gateway->get_merchant_available_terms(), $description);
            TinyAssert::same($expected_calls, $gateway->calls, $description);
        }

        // A forced refresh bypasses the attempt interval; its success anchors the clock for the next page view.
        WC_Twoinc::reset_merchant_record_memo();
        $GLOBALS['__twoinc_test_options'][$attempted] = time();
        $gateway->calls = 0;
        $gateway->responses = [['response' => ['code' => 200], 'body' => json_encode(['available_terms' => [30, 60, 90]])]];
        TinyAssert::same(true, $gateway->refresh_merchant_record_caches(true), 'a forced refresh ignores the attempt interval');
        TinyAssert::same(1, $gateway->calls);
        TinyAssert::true(
            (int) ($GLOBALS['__twoinc_test_options'][$stamp] ?? 0) >= time() - 5,
            'a successful forced refresh must anchor the clock'
        );
        $gateway->calls = 0;
        WC_Twoinc::reset_merchant_record_memo();
        TinyAssert::same([30, 60, 90], $gateway->get_merchant_available_terms());
        TinyAssert::same(0, $gateway->calls, 'the anchored clock must serve the next request from cache');

        // No API key: no fetch attempted. The stamp must be cold and a
        // sentinel response queued, or this would pass on the clock alone
        // without ever exercising the api_key guard.
        $next_request();
        $bare = clone $gateway;
        $bare->options = [];
        $bare->calls = 0;
        $bare->responses = [['response' => ['code' => 200], 'body' => json_encode(['available_terms' => [7]])]];
        $bare->get_merchant_available_terms();
        TinyAssert::same(0, $bare->calls);
    }

    /**
     * Given no last-known-good term list, when a fetch cannot resolve one, then the
     * state names the real cause and the copy blames the API key only where the API
     * rejected it.
     */
    /**
     * Gateway with a resolved term list already cached, so the state under test
     * is "figures on screen" rather than "figures being fetched". No response is
     * queued: a refresh attempt that reached the wire would be a test bug.
     */
    private static function cachedTermsGateway(): WC_Twoinc
    {
        return new class () extends WC_Twoinc {
            public $options = ['api_key' => 'key', 'merchant_id' => 'mid'];

            public function __construct()
            {
            }

            public function get_merchant_id()
            {
                return $this->options['merchant_id'] ?? 'mid';
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function update_option($key, $value = '')
            {
                $this->options[$key] = $value;
                return true;
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                throw new RuntimeException('no fetch should be attempted with fresh clocks');
            }
        };
    }

    /**
     * Seed a resolved term list read $age_seconds ago, with $error on record (or
     * none). The attempt clock is set to now so the read path does not try to
     * refresh while the test is judging what it displays.
     */
    private static function seedMerchantFigures(int $age_seconds, ?array $error): void
    {
        $now = time();
        $GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_available_terms')] = json_encode([30, 60]);
        $GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on')] = $now - $age_seconds;
        $GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_record_attempted_on')] = $now;
        if ($error === null) {
            unset($GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_record_last_error')]);
        } else {
            $GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_record_last_error')] = $error;
        }
        WC_Twoinc::reset_merchant_record_memo();
    }

    /**
     * The state resolved before the recorded failure was ever read, so
     * figures served from cache while refreshes kept failing were indistinguishable
     * from figures read a moment ago.
     */
    private static function testStaleMerchantFiguresAreNeverPresentedAsCurrent(): void
    {
        $ttl = WC_Twoinc::MERCHANT_RECORD_TTL;
        $failure = ['status' => 'unreachable', 'code' => null, 'at' => time()];
        $cases = [
            [60, null, false, null, 'read a minute ago with nothing on record'],
            [$ttl + 60, ['status' => 'invalid_key', 'code' => 401, 'at' => time()], true, 'invalid_key', 'old and refusing to refresh with a rejected key'],
            [$ttl - 60, null, false, null, 'read inside the refresh window'],
            [$ttl + 60, null, true, null, 'read longer ago than the refresh window'],
            [60, $failure, true, 'unreachable', 'read a minute ago but the newest refresh failed'],
            [$ttl + 60, $failure, true, 'unreachable', 'old and still failing to refresh'],
        ];

        foreach ($cases as $case) {
            list($age, $error, $expected_stale, $expected_reason, $description) = $case;
            self::seedMerchantFigures($age, $error);
            $state = self::cachedTermsGateway()->get_merchant_terms_state();

            TinyAssert::same('resolved', $state['state'], "state for figures $description");
            TinyAssert::same(2, $state['count'], "term count for figures $description");
            TinyAssert::same($expected_stale, $state['stale'], "staleness of figures $description");
            TinyAssert::same($expected_reason, $state['reason'], "recorded cause beside figures $description");
        }
    }

    /**
     * Whether the health summary painted one labelled row in its OK green
     * (#2a7f2a) rather than its warning red — read off the rendered row so a
     * changed `ok` flag that never reaches the screen cannot pass.
     */
    private static function healthRowIsGreen(string $html, string $label): bool
    {
        if (preg_match('/<strong>' . preg_quote($label, '/') . ':<\\/strong>\\s*<span style="color:([^;"]+)/', $html, $m) !== 1) {
            throw new RuntimeException("health summary has no row labelled '$label'");
        }

        return trim($m[1]) === '#2a7f2a';
    }

    /**
     * `reason` is nulled once no API key is stored, to leave the
     * withhold log line's shape alone — so a display branching on it would
     * claim recent figures are out of date when the real cause is a failed
     * refresh.
     */
    private static function testTheNoKeyStateStillNamesTheRealStalenessCause(): void
    {
        self::seedMerchantFigures(60, ['status' => 'unreachable', 'code' => null, 'at' => time()]);
        $GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_available_terms')] = json_encode([]);
        WC_Twoinc::reset_merchant_record_memo();

        $keyless = new class () extends WC_Twoinc {
            public function __construct()
            {
            }

            public function get_merchant_id()
            {
                return 'mid';
            }

            public function get_option($key, $empty_value = null)
            {
                return $empty_value ?? '';
            }
        };
        $state = $keyless->get_merchant_terms_state();

        TinyAssert::same('not_configured', $state['state']);
        TinyAssert::same(null, $state['reason'], 'the gate-facing cause stays null with no key stored');
        TinyAssert::same(true, $state['refresh_failed'], 'but the display can still see the failure');
        TinyAssert::same(
            false,
            strpos(self::describeAge($state), 'out of date') !== false,
            'so recent figures are not called out of date'
        );
        TinyAssert::true(
            strpos(self::describeAge($state), 'failed') !== false,
            'and the failure is named instead'
        );
    }

    /** The age row's rendered text for one state. */
    private static function describeAge(array $state): string
    {
        $method = new ReflectionMethod(WC_Twoinc::class, 'describe_merchant_record_age');
        $method->setAccessible(true);

        return (string) $method->invoke(null, $state);
    }

    /**
     * The install health summary marked the figures green on any check
     * timestamp above zero, so a merchant looking at values fetched days earlier
     * during an outage that was still going on saw them as current and healthy.
     */
    private static function testHealthSummaryIsGreenOnlyWhileTheFiguresAreCurrent(): void
    {
        $ttl = WC_Twoinc::MERCHANT_RECORD_TTL;
        $failure = ['status' => 'unreachable', 'code' => null, 'at' => time()];
        // Which of the two wordings is expected, or '' for a green row. Figures
        // read minutes ago whose refresh then failed are NOT out of date: the
        // attempt to replace them did not land, which is a different sentence.
        $cases = [
            [60, null, '', '', 'figures read a minute ago'],
            [$ttl + 86400, null, 'these figures are out of date', 'out of date', 'figures read a day past the refresh window'],
            [60, $failure, 'last attempt to refresh these figures failed', 'last refresh failed', 'recent figures whose newest refresh failed'],
            [$ttl + 86400, $failure, 'last attempt to refresh these figures failed', 'last refresh failed', 'old figures still failing to refresh'],
        ];

        foreach ($cases as $case) {
            list($age, $error, $age_wording, $terms_wording, $description) = $case;
            $green = $age_wording === '';
            self::seedMerchantFigures($age, $error);
            $html = self::cachedTermsGateway()->generate_two_health_checklist_html('two_health_checklist', ['title' => 'Health']);

            TinyAssert::same($green, self::healthRowIsGreen($html, 'Merchant profile last read'), "the age row colour for $description");
            TinyAssert::same($green, self::healthRowIsGreen($html, 'Payment terms'), "the terms row colour for $description");
            if ($green) {
                TinyAssert::same(false, strpos($html, 'out of date') !== false, "no warning wording for $description");
                TinyAssert::same(false, strpos($html, 'refresh failed') !== false, "no failure wording for $description");
                continue;
            }
            TinyAssert::true(strpos($html, $age_wording) !== false, "the age row says '$age_wording' for $description");
            TinyAssert::true(strpos($html, $terms_wording) !== false, "the terms row says '$terms_wording' for $description");
            TinyAssert::true(
                strpos($html, 'Refresh merchant profile') !== false,
                "the warning names what to do for $description"
            );
            // The two causes must not be conflated in either direction.
            $other = $age_wording === 'these figures are out of date'
                ? 'last attempt to refresh these figures failed'
                : 'these figures are out of date';
            TinyAssert::same(false, strpos($html, $other) !== false, "the other cause is not claimed for $description");
        }
    }

    private static function testUnresolvedTermSetNamesItsRealCause(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public $options = ['api_key' => 'key'];
            public $responses = [];

            public function __construct()
            {
            }

            public function get_merchant_id()
            {
                return $this->options['merchant_id'] ?? 'mid';
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function update_option($key, $value = '')
            {
                $this->options[$key] = $value;
                return true;
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                return array_shift($this->responses);
            }
        };
        $stamp = WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on');
        $attempted = WC_Twoinc_Brand::prefixed_name('merchant_record_attempted_on');
        $terms_option = WC_Twoinc_Brand::prefixed_name('merchant_available_terms');
        $error_option = WC_Twoinc_Brand::prefixed_name('merchant_record_last_error');
        // The route that reaches this state: an install with nothing cached and no attempt yet.
        $cold = static function () use ($stamp, $attempted, $terms_option, $error_option) {
            unset(
                $GLOBALS['__twoinc_test_options'][$stamp],
                $GLOBALS['__twoinc_test_options'][$attempted],
                $GLOBALS['__twoinc_test_options'][$terms_option],
                $GLOBALS['__twoinc_test_options'][$error_option]
            );
            WC_Twoinc::reset_merchant_record_memo();
        };

        $causes = [
            [new WP_Error('http_request_failed', 'down'), 'fetch_failed', 'unreachable', null, 'a transport failure or timeout reads as unreachable'],
            [['response' => ['code' => 503], 'body' => '{}'], 'fetch_failed', 'service_error', 503, 'a 5xx carries its status'],
            [['response' => ['code' => 401], 'body' => '{}'], 'fetch_failed', 'invalid_key', 401, 'a 401 is the one arm that implicates the API key'],
            [['response' => ['code' => 429], 'body' => '{}'], 'fetch_failed', 'rate_limited', 429, 'a 429 is a rate limit, not a generic error'],
            [['response' => ['code' => 418], 'body' => '{}'], 'fetch_failed', 'error', 418, 'any other status is reported with its status'],
            [['response' => ['code' => 200], 'body' => json_encode(['available_terms' => []])], 'none_offered', null, null, 'an explicit empty list is an account offering nothing'],
            [['response' => ['code' => 200], 'body' => json_encode(['due_in_days' => 14])], 'not_reported', null, null, 'a record with no term field is not the same as an empty list'],
        ];
        foreach ($causes as $case) {
            list($response, $expected_state, $expected_reason, $expected_code, $description) = $case;
            $cold();
            $gateway->responses = [$response];

            $state = $gateway->get_merchant_terms_state();
            TinyAssert::same($expected_state, $state['state'], $description);
            TinyAssert::same($expected_reason, $state['reason'], $description);
            TinyAssert::same($expected_code, $state['code'], $description);

            $notice = $gateway->get_merchant_terms_notice();
            TinyAssert::true($notice !== '', $description . ': an unresolved set must be explained');
            TinyAssert::true(
                strpos($notice, 'stays available') !== false
                && strpos($notice, 'no payment term') !== false,
                $description . ': the consequence must be stated, and it is no longer a withhold'
            );
            TinyAssert::same(
                $expected_state === 'fetch_failed',
                strpos($notice, 'never been read successfully') !== false,
                $description . ': the last successful read is reported as found'
            );
            TinyAssert::same(
                $expected_reason === 'invalid_key',
                strpos($notice, 'rejected the saved API key') !== false,
                $description . ': a rejection is claimed only where the API rejected it'
            );
            // A read that failed names the fields to check; a
            // successful read of an account offering nothing does not.
            TinyAssert::same(
                in_array($expected_state, ['fetch_failed', 'never_fetched', 'not_configured'], true),
                strpos($notice, 'API key" and "Environment" settings') !== false,
                $description . ': the fields to check are named only where the read failed'
            );
            if ($expected_code !== null) {
                TinyAssert::true(
                    strpos($notice, 'HTTP ' . $expected_code) !== false,
                    $description . ': the status must reach the merchant'
                );
            }
        }

        // Configured, throttled, nothing ever attempted: no cause to report.
        $cold();
        $GLOBALS['__twoinc_test_options'][$attempted] = time();
        $gateway->responses = [];
        TinyAssert::same('never_fetched', $gateway->get_merchant_terms_state()['state']);

        // A success clears the cause, so no later render can report a stale one.
        $cold();
        $gateway->responses = [new WP_Error('http_request_failed', 'down')];
        $gateway->get_merchant_terms_state();
        TinyAssert::true(is_array($GLOBALS['__twoinc_test_options'][$error_option] ?? null), 'a failed fetch records its cause');
        unset($GLOBALS['__twoinc_test_options'][$attempted]);
        WC_Twoinc::reset_merchant_record_memo();
        $gateway->responses = [['response' => ['code' => 200], 'body' => json_encode(['available_terms' => [30]])]];
        TinyAssert::same('resolved', $gateway->get_merchant_terms_state()['state']);
        TinyAssert::true($gateway->get_merchant_terms_state()['checked_on'] > 0, 'a resolved set still reports when it was read');
        TinyAssert::same(null, $GLOBALS['__twoinc_test_options'][$error_option] ?? null, 'a success clears the recorded cause');

        // Last-known-good outranks a failed refresh.
        unset($GLOBALS['__twoinc_test_options'][$stamp], $GLOBALS['__twoinc_test_options'][$attempted]);
        WC_Twoinc::reset_merchant_record_memo();
        $gateway->responses = [new WP_Error('http_request_failed', 'down')];
        $served = $gateway->get_merchant_terms_state();
        TinyAssert::same('resolved', $served['state'], 'a failed refresh over a cached list stays resolved');
        TinyAssert::same('', $gateway->get_merchant_terms_notice(), 'a served cached list needs no explanation');
        TinyAssert::same(true, $served['stale'], 'a resolved set standing over a failed refresh is not current');
        TinyAssert::same('unreachable', $served['reason'], 'and it says what the failed refresh hit');

        // The one state where pointing at the API key is correct.
        $cold();
        $bare = clone $gateway;
        $bare->options = [];
        TinyAssert::same('not_configured', $bare->get_merchant_terms_state()['state']);
        TinyAssert::true(strpos($bare->get_merchant_terms_notice(), 'No API key is saved') !== false);

        // A saved key whose identity never resolved is not "no key saved".
        $cold();
        $unidentified = clone $gateway;
        $unidentified->options = ['api_key' => 'key', 'merchant_id' => ''];
        TinyAssert::same('never_fetched', $unidentified->get_merchant_terms_state()['state']);
        TinyAssert::same(
            false,
            strpos($unidentified->get_merchant_terms_notice(), 'No API key is saved') !== false,
            'a saved key must not be reported as missing'
        );
    }

    private static function testMerchantAvailableTermsInvalidatedOnMerchantIdChange(): void
    {
        $terms_option = WC_Twoinc_Brand::prefixed_name('merchant_available_terms');
        $stamp = WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on');
        $GLOBALS['__twoinc_test_options'][$terms_option] = '[30,60]';
        $GLOBALS['__twoinc_test_options'][$stamp] = 999;

        $gateway = new class () extends WC_Twoinc {
            public $options = [
                'api_key' => 'key',
                'merchant_id' => 'old-merchant',
            ];
            public $responses = [];

            public function __construct()
            {
            }

            public function get_twoinc_checkout_host()
            {
                return 'https://api.example';
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function update_option($key, $value = '')
            {
                $this->options[$key] = $value;
                return true;
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                return array_shift($this->responses);
            }
        };

        // Saved key re-verifies to a DIFFERENT merchant: the old merchant's
        // cached term list must be dropped (serve-stale would otherwise pin
        // it under the new identity).
        $gateway->responses[] = ['response' => ['code' => 200], 'body' => json_encode(['id' => 'new-merchant', 'short_name' => 'nm'])];
        $gateway->verify_api_key();
        TinyAssert::same('new-merchant', $gateway->options['merchant_id']);
        TinyAssert::same(false, array_key_exists($terms_option, $GLOBALS['__twoinc_test_options']));
        TinyAssert::same(false, array_key_exists($stamp, $GLOBALS['__twoinc_test_options']));

        // Same merchant re-verifying does NOT drop the cache
        $GLOBALS['__twoinc_test_options'][$terms_option] = '[30,60]';
        $GLOBALS['__twoinc_test_options'][$stamp] = time();
        $gateway->responses[] = ['response' => ['code' => 200], 'body' => json_encode(['id' => 'new-merchant', 'short_name' => 'nm'])];
        $gateway->verify_api_key();
        TinyAssert::same('[30,60]', $GLOBALS['__twoinc_test_options'][$terms_option]);
    }

    /**
     * TWO-25498: settings must survive deactivation regardless of
     * the "Clear settings on uninstall" toggle — only uninstall (a separate,
     * static entry point; see the next test) may wipe them, matching
     * magento-plugin/prestashop-plugin. Deactivation only stops the
     * recurring FX refresh, which as_unschedule_all_actions() has no
     * observable state to assert on here beyond "no fatal, no exception".
     */
    private static function testDeactivationNeverClearsSettings(): void
    {
        $settings_option = 'woocommerce_woocommerce-gateway-tillit_settings';
        $GLOBALS['__twoinc_test_options'][$settings_option] = ['api_key' => 'key', 'clear_options_on_uninstall' => 'yes'];

        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = 'woocommerce-gateway-tillit';
            }
        };
        $gateway->on_deactivate_plugin();

        TinyAssert::true(array_key_exists($settings_option, $GLOBALS['__twoinc_test_options']), 'deactivation must never clear settings, even with the toggle on');
    }

    private static function testUninstallCleanupClearsSettingsAndTermCache(): void
    {
        $settings_option = 'woocommerce_woocommerce-gateway-tillit_settings';
        $terms_option = WC_Twoinc_Brand::prefixed_name('merchant_available_terms');
        $checked_option = WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on');
        $attempted_option = WC_Twoinc_Brand::prefixed_name('merchant_record_attempted_on');
        $fallback_option = WC_Twoinc_Brand::prefixed_name('shipping_tax_from_shop_rates');

        $seed = static function (?string $clear) use ($settings_option, $terms_option, $checked_option, $attempted_option, $fallback_option) {
            $settings = ['api_key' => 'key'];
            if ($clear !== null) {
                $settings['clear_options_on_uninstall'] = $clear;
            }
            $GLOBALS['__twoinc_test_options'] = [
                $settings_option => $settings,
                $terms_option => '[30,60]',
                $checked_option => 999,
                $attempted_option => 998,
                $fallback_option => 'yes',
            ];
        };

        // Toggle key absent from the settings blob: the state every merchant
        // who never opened the toggle is in. Default is no-wipe, so nothing
        // is deleted — same contract as an explicit 'no'.
        $seed(null);
        WC_Twoinc::maybe_clear_settings_on_uninstall();
        TinyAssert::true(array_key_exists($settings_option, $GLOBALS['__twoinc_test_options']));
        TinyAssert::true(array_key_exists($terms_option, $GLOBALS['__twoinc_test_options']));
        TinyAssert::true(array_key_exists($checked_option, $GLOBALS['__twoinc_test_options']));

        // Toggle off: uninstall leaves everything in place.
        $seed('no');
        WC_Twoinc::maybe_clear_settings_on_uninstall();
        TinyAssert::true(array_key_exists($settings_option, $GLOBALS['__twoinc_test_options']));
        TinyAssert::true(array_key_exists($terms_option, $GLOBALS['__twoinc_test_options']));
        TinyAssert::true(array_key_exists($checked_option, $GLOBALS['__twoinc_test_options']));

        // Toggle on: settings blob AND the dedicated term-cache options go —
        // the cache lives outside the settings blob (TWO-24812), so clearing
        // only the blob would leave orphaned rows.
        $seed('yes');
        WC_Twoinc::maybe_clear_settings_on_uninstall();
        TinyAssert::same(false, array_key_exists($settings_option, $GLOBALS['__twoinc_test_options']));
        TinyAssert::same(false, array_key_exists($terms_option, $GLOBALS['__twoinc_test_options']));
        TinyAssert::same(false, array_key_exists($checked_option, $GLOBALS['__twoinc_test_options']));
        TinyAssert::same(false, array_key_exists($attempted_option, $GLOBALS['__twoinc_test_options']));
        TinyAssert::same(false, array_key_exists($fallback_option, $GLOBALS['__twoinc_test_options']));
    }

    /**
     * Gateway fake over a scripted merchant-record fetch, with the freshness
     * stamps and the per-request memo cleared so each use fetches once.
     * Returns the anonymous class, not WC_Twoinc: callers script `$responses`
     * and read `$calls` off it.
     */
    private static function merchantRecordGateway()
    {
        unset(
            $GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on')],
            $GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_record_attempted_on')]
        );
        WC_Twoinc::reset_merchant_record_memo();

        return new class () extends WC_Twoinc {
            public $options = [
                'api_key' => 'key',
                'merchant_id' => 'mid',
            ];
            public $responses = [];
            public $calls = 0;

            public function __construct()
            {
            }

            public function get_merchant_id()
            {
                return 'mid';
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function update_option($key, $value = '')
            {
                $this->options[$key] = $value;
                return true;
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                $this->calls++;
                return array_shift($this->responses);
            }
        };
    }

    /**
     * The stored row distinguishes a merchant with no default term from one
     * whose default is a real day count; only the display reader stands 14 in
     * for it, so the term resolver cannot preselect a term nobody granted.
     */
    private static function testMerchantDefaultTermStoredValueDistinguishesUnset(): void
    {
        $cases = [
            [['due_in_days' => 21], 21, 21, 21, 'a real default term is stored and read back'],
            [[], 0, null, 14, 'a record with no default term stores 0'],
            [['due_in_days' => null], 0, null, 14, 'an explicit null stores 0'],
            [['due_in_days' => 0], 0, null, 14, 'a zero is not a term'],
        ];

        foreach ($cases as [$extra, $expected_stored, $expected_default, $expected_display, $description]) {
            $gateway = self::merchantRecordGateway();
            $gateway->responses[] = [
                'response' => ['code' => 200],
                'body' => json_encode($extra + ['available_terms' => [14, 30]]),
            ];

            TinyAssert::same($expected_default, $gateway->get_merchant_default_term(), $description);
            TinyAssert::same(
                $expected_stored,
                (int) $GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_due_in_days')],
                $description . ' (stored)'
            );
            TinyAssert::same($expected_display, $gateway->get_merchant_due_in_days(), $description . ' (display)');
        }
    }

    /**
     * A shop whose stored merchant id is missing or stale resolves it from the API key and refetches (TWO-26309):
     * the record no longer 404s until the next key save.
     */
    private static function testMerchantRecordResolvesAMissingOrStaleMerchantId(): void
    {
        $ok = ['response' => ['code' => 200], 'body' => json_encode(['due_in_days' => 14])];
        $verify = ['response' => ['code' => 200], 'body' => json_encode(['id' => 'new-mid', 'short_name' => 'acme'])];
        $missing = ['response' => ['code' => 404], 'body' => '{}'];
        // [stored id, responses in order, expected endpoints, expected stored id, record fetched, description]
        $cases = [
            ['mid', [$ok], ['/v1/merchant/mid'], 'mid', true, 'a good id is fetched once'],
            ['', [$verify, $ok], ['/v1/merchant/verify_api_key', '/v1/merchant/new-mid'], 'new-mid', true, 'no id: resolved from the key, then fetched'],
            ['mid', [$missing, $verify, $ok], ['/v1/merchant/mid', '/v1/merchant/verify_api_key', '/v1/merchant/new-mid'], 'new-mid', true, 'a 404: resolved and refetched'],
            ['', [new WP_Error('http_request_failed', 'down')], ['/v1/merchant/verify_api_key'], '', false, 'no id and verify fails: no record, logged'],
        ];
        foreach ($cases as [$stored, $responses, $endpoints, $id, $fetched, $description]) {
            WC_Twoinc::reset_merchant_record_memo();
            $gateway = new class ($stored) extends WC_Twoinc {
                public $options;
                public $responses = [];
                public $endpoints = [];

                public function __construct($stored)
                {
                    $this->options = ['api_key' => 'key', 'merchant_id' => $stored];
                }

                public function get_twoinc_checkout_host()
                {
                    return 'https://api.example';
                }

                public function get_option($key, $empty_value = null)
                {
                    return $this->options[$key] ?? $empty_value ?? '';
                }

                public function update_option($key, $value = '')
                {
                    $this->options[$key] = $value;
                    return true;
                }

                public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
                {
                    $this->endpoints[] = $endpoint;
                    return array_shift($this->responses);
                }
            };
            $gateway->responses = $responses;
            $GLOBALS['__twoinc_test_logs'] = [];
            $fetch = new ReflectionMethod(WC_Twoinc::class, 'fetch_merchant_record');
            $fetch->setAccessible(true);
            $record = $fetch->invoke($gateway);
            TinyAssert::same($endpoints, $gateway->endpoints, "$description: requests");
            TinyAssert::same($id, (string) $gateway->options['merchant_id'], "$description: stored id");
            TinyAssert::same($fetched, is_array($record), "$description: record");
            if ($stored !== $id || !$fetched) {
                TinyAssert::true(strpos(json_encode($GLOBALS['__twoinc_test_logs']), 'Merchant record: ') !== false, "$description: logged");
            }
        }
        WC_Twoinc::reset_merchant_record_memo();
    }

    private static function testMerchantRecordFetchSharedAcrossConsumersAndOffTheBlob(): void
    {
        $gateway = self::merchantRecordGateway();

        $record = [
            'due_in_days' => 21,
            'min_order_amount' => 100,
            'min_order_currency' => 'nok',
            'min_order_basis' => 'net',
            'available_terms' => [30, 60],
            'surcharge_limit_amount' => 25,
            'surcharge_limit_currency' => 'eur',
        ];
        $gateway->responses[] = ['response' => ['code' => 200], 'body' => json_encode($record)];

        // All four consumers in one request: exactly ONE wire fetch
        TinyAssert::same([30, 60], $gateway->get_merchant_available_terms());
        TinyAssert::same(21, $gateway->get_merchant_due_in_days());
        $minimum = $gateway->get_platform_minimum_order();
        TinyAssert::same(['amount' => 100.0, 'currency' => 'NOK', 'basis' => 'net'], $minimum);
        TinyAssert::same(['amount' => 25.0, 'currency' => 'EUR'], $gateway->get_merchant_surcharge_limit());
        TinyAssert::same(1, $gateway->calls);

        // The caches live in dedicated wp_options, never the settings blob —
        // a frontend TTL-expiry write into the blob can silently revert a
        // concurrent admin settings save (WC_Settings_API::update_option
        // rewrites the whole array from an in-memory snapshot).
        TinyAssert::same(21, (int) $GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_due_in_days')]);
        TinyAssert::true(isset($GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('platform_minimum_order')]));
        TinyAssert::same(false, array_key_exists('merchant_due_in_days', $gateway->options));
        TinyAssert::same(false, array_key_exists('merchant_due_in_days_checked_on', $gateway->options));
        TinyAssert::same(false, array_key_exists('platform_minimum_order', $gateway->options));
        TinyAssert::same(false, array_key_exists('platform_minimum_order_last_checked_on', $gateway->options));

        // Next request past the backstop with the API down: one capped stall
        // total, and every consumer keeps its last-known-good value.
        $GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on')] = time() - WC_Twoinc::MERCHANT_RECORD_TTL - 1;
        unset($GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_record_attempted_on')]);
        WC_Twoinc::reset_merchant_record_memo();
        WC_Twoinc_FX::reset_request_cache();
        $gateway->responses[] = new WP_Error('http_request_failed', 'down');

        TinyAssert::same([30, 60], $gateway->get_merchant_available_terms());
        TinyAssert::same(21, $gateway->get_merchant_due_in_days());
        TinyAssert::same(['amount' => 100.0, 'currency' => 'NOK', 'basis' => 'net'], $gateway->get_platform_minimum_order());
        TinyAssert::same(['amount' => 25.0, 'currency' => 'EUR'], $gateway->get_merchant_surcharge_limit());
        TinyAssert::same(2, $gateway->calls);
    }

    /**
     * An API-key or environment save drops the cached record
     * AND refetches it in the same request, so the admin never looks at the
     * previous identity's commercial values.
     */
    private static function testMerchantRecordRefetchedOnIdentityChangingSave(): void
    {
        $terms_option = WC_Twoinc_Brand::prefixed_name('merchant_available_terms');
        $stamp = WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on');

        // Given a shop on 'old-key'/sandbox with a cached term list, when the
        // settings form posts <api_key>/<checkout_env>, then the cached list is
        // <expected> and the record endpoint was hit <expected_record_calls> times.
        $cases = [
            ['new-key', 'sandbox', null, [45], 1, 2, 'a new API key refetches'],
            ['old-key', 'production', null, [45], 1, 2, 'an environment switch refetches'],
            ['old-key', 'sandbox', null, [30, 60], 0, 0, 'an unrelated save serves the cache'],
            ['new-key', 'sandbox', '20', [45], 1, 2, 'a fixed fee saved with a new key is not judged against the old cap'],
        ];

        foreach ($cases as $case) {
            list($api_key, $env, $fixed_fee, $expected, $expected_record_calls, $expected_capped, $description) = $case;

            $gateway = new class () extends WC_Twoinc {
                public $endpoints = [];
                public $timeouts = [];
                public $responses = [];
                public $test_post_data = [];

                public function __construct()
                {
                    $this->id = WC_Twoinc_Brand::get('gateway_id');
                }

                public function get_twoinc_checkout_host()
                {
                    return 'https://api.example';
                }

                public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
                {
                    $this->endpoints[] = $endpoint;
                    $this->timeouts[] = $timeout;
                    return array_shift($this->responses);
                }
            };
            $gateway->init_form_fields();
            $GLOBALS['__twoinc_test_options'] = [
                $gateway->get_option_key() => [
                    'api_key' => 'old-key',
                    'checkout_env' => 'sandbox',
                    'merchant_id' => 'mid',
                ],
                $terms_option => '[30,60]',
                $stamp => time(),
                WC_Twoinc_Brand::prefixed_name('merchant_surcharge_limit') => json_encode(['amount' => 10.0, 'currency' => 'EUR']),
            ];
            // The real constructor's init_settings(); the stub does not resolve settings lazily.
            $gateway->init_settings();
            WC_Twoinc::reset_merchant_record_memo();
            $gateway->test_post_data = [
                $gateway->get_field_key('api_key') => $api_key,
                $gateway->get_field_key('checkout_env') => $env,
            ];
            if ($fixed_fee !== null) {
                $gateway->test_post_data[$gateway->get_field_key('surcharge_grid')] = [30 => ['fixed' => $fixed_fee]];
            }
            // Pre-save verify, post-save merchant_id re-resolution, then the record.
            $gateway->responses = [
                ['response' => ['code' => 200], 'body' => json_encode(['id' => 'mid', 'short_name' => 'sn'])],
                ['response' => ['code' => 200], 'body' => json_encode(['id' => 'mid', 'short_name' => 'sn'])],
                ['response' => ['code' => 200], 'body' => json_encode(['available_terms' => [45]])],
            ];

            $gateway->process_admin_options();

            TinyAssert::same(
                [],
                array_values(array_filter($gateway->errors, static function ($error) {
                    return strpos($error, 'exceeds the maximum') !== false;
                })),
                $description . ': the fee must not be refused'
            );
            TinyAssert::same($expected, $gateway->get_merchant_available_terms(), $description);
            TinyAssert::same(
                $expected_record_calls,
                count(array_filter($gateway->endpoints, static function ($endpoint) {
                    return $endpoint === '/v1/merchant/mid';
                })),
                $description
            );
            // Post-save calls are capped (in series, admin waiting); the count guards an empty slice.
            $capped = array_slice($gateway->timeouts, 1);
            TinyAssert::same($expected_capped, count($capped), $description . ': wrong number of post-save calls');
            foreach ($capped as $timeout) {
                TinyAssert::same(10, $timeout, $description . ': an uncapped call would stall the save');
            }
        }
    }

    /**
     * The record is refreshed nightly at midnight site time,
     * which is what lands a commercial change within a day without putting a
     * fetch on any checkout render.
     */
    private static function testNightlyMerchantRecordRefreshScheduledAtLocalMidnight(): void
    {
        $hook = WC_Twoinc::merchant_record_refresh_hook();
        // Brand-prefixed like the FX hook: two brand overlays on one site must
        // not share one scheduled event.
        TinyAssert::same(WC_Twoinc_Brand::prefixed_name('merchant_record_refresh'), $hook);
        // Site timezone, and whether midnight there is behind or ahead of UTC's.
        $cases = [
            ['UTC', 'a site on UTC'],
            ['Europe/Oslo', 'a site ahead of UTC'],
            ['America/Los_Angeles', 'a site behind UTC'],
        ];

        foreach ($cases as $case) {
            list($timezone, $description) = $case;
            $GLOBALS['__twoinc_test_timezone'] = $timezone;
            $GLOBALS['__twoinc_test_cron'] = [];

            WC_Twoinc::schedule_merchant_record_refresh();

            $scheduled = $GLOBALS['__twoinc_test_cron'][$hook] ?? null;
            TinyAssert::true(is_array($scheduled), $description . ': nothing was scheduled');
            TinyAssert::same('daily', $scheduled['recurrence'], $description);
            $local = (new DateTime('@' . $scheduled['timestamp']))->setTimezone(new DateTimeZone($timezone));
            TinyAssert::same('00:00:00', $local->format('H:i:s'), $description . ': not midnight site time');
            TinyAssert::true($scheduled['timestamp'] > time(), $description . ': midnight already passed');

            // Idempotent: a second boot must not move the schedule.
            $first = $scheduled['timestamp'];
            WC_Twoinc::schedule_merchant_record_refresh();
            TinyAssert::same($first, $GLOBALS['__twoinc_test_cron'][$hook]['timestamp'], $description);
        }

        $GLOBALS['__twoinc_test_timezone'] = 'Europe/Oslo';

        // 'daily' is a fixed 86400 anchored once, so a DST shift leaves the
        // event an hour off local midnight for good unless it is re-anchored.
        // Offsets are applied to a real local midnight.
        $midnight = (new DateTime('tomorrow midnight', new DateTimeZone('Europe/Oslo')))->getTimestamp();
        $drift = [
            [0, false, 'an event already at local midnight is left alone'],
            [3600, true, 'an event an hour late is re-anchored'],
            [-3600, true, 'an event an hour early is re-anchored'],
        ];
        foreach ($drift as $case) {
            list($offset, $expect_reanchor, $description) = $case;
            $GLOBALS['__twoinc_test_cron'] = [
                $hook => ['timestamp' => $midnight + $offset, 'recurrence' => 'daily'],
            ];

            WC_Twoinc::schedule_merchant_record_refresh();

            $timestamp = $GLOBALS['__twoinc_test_cron'][$hook]['timestamp'];
            TinyAssert::same($expect_reanchor, $timestamp !== $midnight + $offset, $description);
            $local = (new DateTime('@' . $timestamp))->setTimezone(new DateTimeZone('Europe/Oslo'));
            TinyAssert::same('00:00:00', $local->format('H:i:s'), $description);
        }

        // The anchor is judged on the resolved target timestamp, never on a
        // wall-clock hour: where a DST jump skips local midnight PHP resolves
        // 'tomorrow midnight' to 01:00, and an '00:00' test would clear and
        // reschedule the event on every request for good. America/Havana
        // 2026-03-08 is such a night.
        $havana = new DateTimeZone('America/Havana');
        $skipped = (new DateTime('2026-03-08 00:00:00', $havana))->getTimestamp();
        TinyAssert::same(
            '01:00',
            (new DateTime('@' . $skipped))->setTimezone($havana)->format('H:i'),
            'the fixture night must be one where local midnight does not exist'
        );
        $is_anchored = new ReflectionMethod(WC_Twoinc::class, 'is_on_refresh_anchor');
        $is_anchored->setAccessible(true);
        $anchor = [
            [$skipped, true, 'an event on a target that resolved to 01:00 is on-anchor'],
            [$skipped + 86400 * 3, true, 'whole days on from the target is still on-anchor'],
            [$skipped - 86400 * 2, true, 'whole days before the target is still on-anchor'],
            [$skipped + 120, true, 'a couple of minutes off is within tolerance'],
            [$skipped + 86400 - 120, true, 'a couple of minutes short of a whole day is within tolerance'],
            [$skipped + 3600, false, 'a DST-sized hour late is drift'],
            [$skipped - 3600, false, 'a DST-sized hour early is drift'],
        ];
        foreach ($anchor as $case) {
            list($next, $expected, $description) = $case;
            TinyAssert::same($expected, $is_anchored->invoke(null, $next, $skipped), $description);
        }

        $GLOBALS['__twoinc_test_timezone'] = 'UTC';

        // Deactivation stops it: an event with no listener otherwise keeps
        // firing while the plugin is off.
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }
        };
        $gateway->on_deactivate_plugin();
        TinyAssert::same(false, wp_next_scheduled($hook));
    }

    /**
     * The gateway's constructor reads the record, and on a clock a backstop old that read is a GET;
     * the forced refresh that follows must reuse it, whether or not the gateway was already built.
     */
    private static function testForcedRefreshEntryPointsSpendOneFetchNotTwo(): void
    {
        $stamp = WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on');
        $terms_option = WC_Twoinc_Brand::prefixed_name('merchant_available_terms');
        $instance = new ReflectionProperty(WC_Twoinc::class, 'instance');
        $instance->setAccessible(true);

        // A fresh request on a clock a backstop old, which is what the previous night left.
        $next_request = static function () use ($stamp, $terms_option, $instance) {
            $GLOBALS['__twoinc_test_options'] = [
                'woocommerce_woocommerce-gateway-tillit_settings' => ['api_key' => 'key', 'merchant_id' => 'mid'],
                $stamp => time() - WC_Twoinc::MERCHANT_RECORD_TTL - 1,
                $terms_option => '[30]',
            ];
            $GLOBALS['__twoinc_test_http_calls'] = [];
            $GLOBALS['__twoinc_test_http_response'] = ['response' => ['code' => 200], 'body' => json_encode(['available_terms' => [45]]), 'headers' => []];
            WC_Twoinc::reset_merchant_record_memo();
            $instance->setValue(null, null);
        };
        $record_fetches = static function () {
            return count(array_filter($GLOBALS['__twoinc_test_http_calls'], static function ($call) {
                return strpos($call['url'], '/v1/merchant/mid') !== false;
            }));
        };

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf_token' => 'valid'];
        $GLOBALS['__twoinc_test_nonce_verify_result'] = 1;
        $GLOBALS['__twoinc_test_caps'] = ['manage_options'];
        try {
            // The control: WooCommerce's own construction pays the read-path fetch.
            $next_request();
            new WC_Twoinc();
            TinyAssert::same(1, $record_fetches(), 'the constructor read fetches on a stale clock');

            $entry_points = [
                [static function () {
                    WC_Twoinc::run_scheduled_merchant_record_refresh();
                }, 'the nightly run'],
                [static function () {
                    $GLOBALS['__twoinc_test_ajax_json'] = null;
                    WC_Twoinc::ajax_refresh_merchant_record();
                    TinyAssert::same(true, $GLOBALS['__twoinc_test_ajax_json']['success'], 'the button must report success');
                }, 'the Diagnostics button'],
            ];
            // Whether WooCommerce already constructed the gateway earlier in the request.
            $shapes = [
                [false, 'on a clean request'],
                [true, 'with the gateway already constructed'],
            ];
            foreach ($entry_points as $entry_point) {
                list($run, $description) = $entry_point;
                foreach ($shapes as $shape) {
                    list($preconstructed, $shape_description) = $shape;
                    $next_request();
                    if ($preconstructed) {
                        new WC_Twoinc();
                    }

                    $run();

                    $label = $description . ' ' . $shape_description;
                    TinyAssert::same(1, $record_fetches(), $label . ' must spend exactly one fetch');
                    TinyAssert::same('[45]', $GLOBALS['__twoinc_test_options'][$terms_option], $label . ' must land the record');
                }
            }
        } finally {
            $instance->setValue(null, null);
            $_POST = [];
            unset($_SERVER['REQUEST_METHOD'], $GLOBALS['__twoinc_test_nonce_verify_result'], $GLOBALS['__twoinc_test_http_response']);
            $GLOBALS['__twoinc_test_caps'] = [];
        }
    }

    /**
     * The Diagnostics "Refresh merchant profile" button
     * refetches on demand, replaces the cache on success, and keeps
     * last-known-good while reporting the failure.
     */
    private static function testOnDemandMerchantRecordRefreshReplacesCacheOrKeepsLastKnownGood(): void
    {
        $terms_option = WC_Twoinc_Brand::prefixed_name('merchant_available_terms');
        $stamp = WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on');

        // A forced refresh ignores the backstop clock, so each case starts
        // from a cache that a normal read would have served untouched.
        $cases = [
            [['response' => ['code' => 200], 'body' => json_encode(['available_terms' => [45]])], true, [45], 'a successful refetch replaces the cache'],
            [new WP_Error('http_request_failed', 'down'), false, [30, 60], 'a transport failure keeps last-known-good'],
            [['response' => ['code' => 500], 'body' => ''], false, [30, 60], 'an error response keeps last-known-good'],
        ];

        foreach ($cases as $case) {
            list($response, $expected_result, $expected_terms, $description) = $case;

            $gateway = new class () extends WC_Twoinc {
                public $responses = [];

                public function __construct()
                {
                }

                public function get_merchant_id()
                {
                    return 'mid';
                }

                public function get_option($key, $empty_value = null)
                {
                    return $key === 'api_key' ? 'key' : ($empty_value ?? '');
                }

                public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
                {
                    return array_shift($this->responses);
                }
            };
            $GLOBALS['__twoinc_test_options'][$terms_option] = '[30,60]';
            $GLOBALS['__twoinc_test_options'][$stamp] = time();
            WC_Twoinc::reset_merchant_record_memo();
            $gateway->responses = [$response];

            TinyAssert::same($expected_result, $gateway->refresh_merchant_record_caches(true), $description);
            TinyAssert::same($expected_terms, $gateway->get_merchant_available_terms(), $description);
        }
    }

    /**
     * The button's endpoint spends the merchant's API key, so the gate is the
     * only thing between an unauthenticated POST and a live refresh.
     */
    private static function testRefreshMerchantRecordAjaxGateRefusesUngatedRequests(): void
    {
        // method, nonce verifies, has manage_options, expected refusal
        $cases = [
            ['GET', true, true, 'Invalid request method', 'a GET is refused'],
            ['POST', false, true, 'Security check failed', 'a request without a valid nonce is refused'],
            ['POST', true, false, 'Insufficient permissions', 'a user without manage_options is refused'],
        ];

        foreach ($cases as $case) {
            list($method, $nonce_ok, $capable, $expected, $description) = $case;
            $_SERVER['REQUEST_METHOD'] = $method;
            $_POST = ['csrf_token' => 'whatever'];
            $GLOBALS['__twoinc_test_nonce_verify_result'] = $nonce_ok ? 1 : false;
            $GLOBALS['__twoinc_test_caps'] = $capable ? ['manage_options'] : [];
            $GLOBALS['__twoinc_test_ajax_json'] = null;

            WC_Twoinc::ajax_refresh_merchant_record();

            $response = $GLOBALS['__twoinc_test_ajax_json'];
            TinyAssert::same(false, $response['success'], $description);
            TinyAssert::same($expected, $response['data']['message'], $description);
        }

        // The nonce is checked before the capability, so a missing token is
        // refused even for an administrator.
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [];
        unset($GLOBALS['__twoinc_test_nonce_verify_result']);
        $GLOBALS['__twoinc_test_caps'] = ['manage_options'];
        $GLOBALS['__twoinc_test_ajax_json'] = null;
        WC_Twoinc::ajax_refresh_merchant_record();
        TinyAssert::same('Security check failed', $GLOBALS['__twoinc_test_ajax_json']['data']['message']);

        $_POST = [];
        $GLOBALS['__twoinc_test_caps'] = [];
        unset($_SERVER['REQUEST_METHOD']);
    }

    private static function testLegacyDaysOnInvoiceOptionRowsDropped(): void
    {
        // TWO-24859: the merchant's default due-in-days cache moved from
        // `days_on_invoice` to `merchant_due_in_days`. No value is carried
        // across - the row is a 1h TTL cache of the merchant record, so the new
        // key self-heals on the first request with an API key - but the old
        // rows must not be left behind as orphans.
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }
        };
        $drop = new ReflectionMethod(WC_Twoinc::class, 'drop_renamed_option_rows');
        $drop->setAccessible(true);

        $legacy_days = WC_Twoinc_Brand::prefixed_name('days_on_invoice');
        $legacy_checked = WC_Twoinc_Brand::prefixed_name('days_on_invoice_checked_on');
        $current_days = WC_Twoinc_Brand::prefixed_name('merchant_due_in_days');

        $GLOBALS['__twoinc_test_options'][$legacy_days] = 21;
        $GLOBALS['__twoinc_test_options'][$legacy_checked] = time();
        $GLOBALS['__twoinc_test_options'][$current_days] = 30;

        $drop->invoke($gateway);

        TinyAssert::same(false, array_key_exists($legacy_days, $GLOBALS['__twoinc_test_options']));
        TinyAssert::same(false, array_key_exists($legacy_checked, $GLOBALS['__twoinc_test_options']));
        // The renamed row is untouched.
        TinyAssert::same(30, $GLOBALS['__twoinc_test_options'][$current_days]);

        // Nothing stored under the legacy names: self-limiting, no writes.
        $drop->invoke($gateway);
        TinyAssert::same(false, array_key_exists($legacy_days, $GLOBALS['__twoinc_test_options']));
        TinyAssert::same(30, $GLOBALS['__twoinc_test_options'][$current_days]);
    }

    private static function testPaymentTermsValidationNonDestructiveOnUnresolvedOrNarrowedList(): void
    {
        // Unresolved backend list (fresh install first save, or API down on
        // a cold cache): the checkboxes were never rendered, so an empty
        // POST is not a merchant choice — stored selection survives, no
        // mandatory-selection throw.
        $gateway = self::validationGateway(['payment_terms_days' => [30, 60]], []);
        TinyAssert::same([30, 60], $gateway->validate_two_payment_terms_field('payment_terms_days', []));

        // Narrowed list between render and save: a previously saved tick
        // outside the current backend list still saves (read-time intersect
        // enforces the live list; save-time must not erase the tick).
        $gateway = self::validationGateway(['payment_terms_days' => [30, 60]], [30, 90]);
        TinyAssert::same([30, 60], $gateway->validate_two_payment_terms_field('payment_terms_days', ['30', '60']));

        // A day in neither the backend list nor the stored subset still drops
        $gateway = self::validationGateway(['payment_terms_days' => [30]], [30, 60]);
        TinyAssert::same([30], $gateway->validate_two_payment_terms_field('payment_terms_days', ['30', '17']));

        // The default-term validator has the same degrade path: nothing
        // rendered/posted keeps the stored default rather than blanking it
        $gateway = self::validationGateway(['payment_terms_days' => [30, 60], 'default_payment_term' => '60'], []);
        TinyAssert::same('60', $gateway->validate_default_payment_term_field('default_payment_term', ''));

        // ...and a saved custom term must not punch through it: with the
        // checkbox field unrendered, the posted custom term (the only thing
        // the degraded form can post) must not repoint the stored default
        $gateway = self::validationGateway(
            ['payment_terms_days' => [30, 60], 'default_payment_term' => '30', 'payment_terms_custom_days' => '45'],
            []
        );
        $custom_key = $gateway->get_field_key('payment_terms_custom_days');
        $_POST[$custom_key] = '45';
        TinyAssert::same('30', $gateway->validate_default_payment_term_field('default_payment_term', '45'));
        unset($_POST[$custom_key]);
    }

    private static function testSurchargeGridPreservesRowsNotOnTheForm(): void
    {
        // Preservation keys on the POSTed row keys (what was actually on
        // the form), not the live term set — the set can shift between
        // render and save, and the sibling terms field validates first.

        // A row for a withdrawn term is not posted and survives untouched
        $gateway = self::validationGateway(
            ['surcharge_grid' => [60 => ['percentage' => '2.5'], 30 => ['fixed' => '9']]],
            [30]
        );
        $saved = $gateway->validate_two_surcharge_grid_field('surcharge_grid', [30 => ['fixed' => '5']]);
        TinyAssert::same(['fixed' => '5'], $saved[30]);
        TinyAssert::same(['percentage' => '2.5'], $saved[60]);

        // Same-save re-tick: the term is back in the offered set, but its
        // row was never rendered — the stored row must still survive
        $gateway = self::validationGateway(
            ['surcharge_grid' => [60 => ['percentage' => '2.5'], 30 => ['fixed' => '9']]],
            [30, 60]
        );
        $saved = $gateway->validate_two_surcharge_grid_field('surcharge_grid', [30 => ['fixed' => '9']]);
        TinyAssert::same(['percentage' => '2.5'], $saved[60]);

        // No rows rendered at all (unresolved list → null POST): the whole
        // stored grid survives instead of being wiped
        $gateway = self::validationGateway(
            ['surcharge_grid' => [60 => ['percentage' => '2.5'], 30 => ['fixed' => '9']]],
            []
        );
        $saved = $gateway->validate_two_surcharge_grid_field('surcharge_grid', null);
        TinyAssert::same(['fixed' => '9'], $saved[30]);
        TinyAssert::same(['percentage' => '2.5'], $saved[60]);

        // A rendered-and-blanked row posts its key with empty cells and is
        // deliberately deleted (blanking is an edit, not an omission)
        $gateway = self::validationGateway(
            ['surcharge_grid' => [30 => ['fixed' => '9']]],
            [30]
        );
        $saved = $gateway->validate_two_surcharge_grid_field('surcharge_grid', [30 => ['fixed' => '', 'percentage' => '', 'limit' => '']]);
        TinyAssert::same(false, array_key_exists(30, $saved));
    }

    /**
     * WC_Twoinc fake for validator tests: in-memory options plus an
     * injectable backend term list (cache-only accessor).
     */
    private static function validationGateway(array $options, array $merchant_terms): WC_Twoinc
    {
        return new class ($options, $merchant_terms) extends WC_Twoinc {
            public $options;
            private $merchant_terms;

            public function __construct($options = [], $merchant_terms = [])
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
                $this->options = $options;
                $this->merchant_terms = $merchant_terms;
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function update_option($key, $value = '')
            {
                $this->options[$key] = $value;
                return true;
            }

            public function get_merchant_available_terms(): array
            {
                return $this->merchant_terms;
            }
        };
    }

    /**
     * The chip fee label goes out already formatted by the store's
     * own price format, so the buyer sees the currency SYMBOL — Magento's
     * priceUtils.formatPrice behaviour, not the currency code the pricing
     * API echoes back. Tags stripped and entities decoded, because the chip
     * is rendered with jQuery `text`.
     */
    private static function testChipFeeAmountCarriesCurrencySymbolNotCode(): void
    {
        TinyAssert::same('€12.50', WC_Twoinc_Payment_Terms::format_fee_amount(12.5, 'EUR'));
        TinyAssert::same('£7.00', WC_Twoinc_Payment_Terms::format_fee_amount(7.0, 'gbp'));
        // A currency with no symbol of its own still formats, and still
        // carries no bare code-after-amount layout.
        TinyAssert::same('kr99.00', WC_Twoinc_Payment_Terms::format_fee_amount(99.0, 'NOK'));
        TinyAssert::true(strpos(WC_Twoinc_Payment_Terms::format_fee_amount(12.5, 'EUR'), 'EUR') === false);
        TinyAssert::true(strpos(WC_Twoinc_Payment_Terms::format_fee_amount(12.5, 'EUR'), '<') === false);
    }

    private static function testPaymentTermsDefaultPreferenceOrder(): void
    {
        $backend = [7, 14, 30, 60, 90];

        $cases = [
            [['payment_terms_days' => ['30', '60'], 'default_payment_term' => '60'], null, 60, 'the admin default wins while it is offered'],
            [['payment_terms_days' => ['7', '30', '60'], 'default_payment_term' => '60'], 7, 60, "the admin default outranks the merchant's own default term"],
            [['payment_terms_days' => ['7', '30', '60'], 'default_payment_term' => '14'], 60, 60, "an unoffered admin default falls through to the merchant's own default term"],
            [['payment_terms_days' => ['7', '30']], 45, 30, 'a merchant default term outside the offered set is ignored'],
            [['payment_terms_days' => ['7', '30']], null, 30, '30 is preferred over a shorter offered term'],
            [['payment_terms_days' => ['7', '14']], null, 7, 'without 30 offered the shortest offered term is used'],
            [['payment_terms_days' => ['60', '90'], 'default_payment_term' => '14'], null, 60, 'an unoffered admin default with no 30 offered falls to the shortest'],
            [[], 30, null, 'no offered term leaves no default at all'],
        ];

        foreach ($cases as [$options, $merchant_default, $expected, $description]) {
            $gateway = self::termsGateway($options, $backend, $merchant_default);
            TinyAssert::same($expected, WC_Twoinc_Payment_Terms::get_default_term($gateway), $description);
        }
    }

    private static function testBuyerFeeShareShapes(): void
    {
        // type none (and unset/invalid): no block at all
        TinyAssert::same(null, WC_Twoinc_Payment_Terms::build_buyer_fee_share(self::termsGateway(['surcharge_type' => 'none']), 30));
        TinyAssert::same(null, WC_Twoinc_Payment_Terms::build_buyer_fee_share(self::termsGateway([]), 30));

        // percentage: the term's grid percentage + buyer_pays basis; no surcharge/cap
        $gateway = self::termsGateway([
            'surcharge_type' => 'percentage',
            'surcharge_grid' => [30 => ['percentage' => '2.5']],
        ]);
        TinyAssert::same(
            ['percentage' => 2.5, 'surcharge_basis' => 'buyer_pays'],
            WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30)
        );

        // percentage with a cap (limit)
        $gateway = self::termsGateway([
            'surcharge_type' => 'percentage',
            'surcharge_grid' => [30 => ['percentage' => '3', 'limit' => '50']],
        ]);
        TinyAssert::same(
            ['percentage' => 3.0, 'surcharge_basis' => 'buyer_pays', 'cap' => 50.0],
            WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30)
        );

        // fixed only: percentage 0.0 (never the API default 100), surcharge present, no cap
        $gateway = self::termsGateway([
            'surcharge_type' => 'fixed',
            'surcharge_grid' => [30 => ['fixed' => '10', 'percentage' => '5', 'limit' => '50']],
        ]);
        TinyAssert::same(
            ['percentage' => 0.0, 'surcharge_basis' => 'buyer_pays', 'surcharge' => 10.0],
            WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30)
        );

        // fixed_and_percentage: both, plus cap
        $gateway = self::termsGateway([
            'surcharge_type' => 'fixed_and_percentage',
            'surcharge_grid' => [30 => ['fixed' => '10', 'percentage' => '2', 'limit' => '40']],
        ]);
        TinyAssert::same(
            ['percentage' => 2.0, 'surcharge_basis' => 'buyer_pays', 'surcharge' => 10.0, 'cap' => 40.0],
            WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30)
        );

        // a term with no grid row → percentage 0.0, no surcharge/cap
        $gateway = self::termsGateway([
            'surcharge_type' => 'percentage',
            'surcharge_grid' => [30 => ['percentage' => '2.5']],
        ]);
        TinyAssert::same(
            ['percentage' => 0.0, 'surcharge_basis' => 'buyer_pays'],
            WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 60)
        );

        // differential: the default term (shortest offered = 14) rides as reference_terms
        $gateway = self::termsGateway([
            'payment_terms_days' => ['14', '60'],
            'surcharge_type' => 'percentage',
            'surcharge_grid' => [60 => ['percentage' => '2']],
            'surcharge_differential' => '1',
        ]);
        TinyAssert::same(
            ['percentage' => 2.0, 'surcharge_basis' => 'buyer_pays', 'reference_terms' => ['type' => 'NET_TERMS', 'duration_days' => 14]],
            WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 60)
        );

        // The reference is the resolved default, so an offered 30 is the basis
        // even against a shorter offered term.
        $gateway = self::termsGateway([
            'payment_terms_days' => ['14', '30'],
            'surcharge_type' => 'percentage',
            'surcharge_grid' => [14 => ['percentage' => '1'], 30 => ['percentage' => '2']],
            'surcharge_differential' => '1',
        ]);
        TinyAssert::same(
            ['percentage' => 1.0, 'surcharge_basis' => 'buyer_pays', 'reference_terms' => ['type' => 'NET_TERMS', 'duration_days' => 30]],
            WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 14)
        );

        // end_of_month: reference_terms carries duration_days_calculated_from
        $gateway = self::termsGateway([
            'payment_terms_days' => ['14', '60'],
            'surcharge_type' => 'percentage',
            'surcharge_grid' => [60 => ['percentage' => '2']],
            'surcharge_differential' => '1',
            'payment_terms_type' => 'end_of_month',
        ]);
        TinyAssert::same(
            ['percentage' => 2.0, 'surcharge_basis' => 'buyer_pays', 'reference_terms' => ['type' => 'NET_TERMS', 'duration_days' => 14, 'duration_days_calculated_from' => 'END_OF_MONTH']],
            WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 60)
        );

        // Fixed amounts are configured in the store currency; when the
        // active checkout currency differs they are FX-converted
        // (TWO-25104 closed the parity gap vs Magento). With no rate ever
        // fetched the surcharge is withheld — a wrong-currency amount is
        // never sent. The conversion itself is covered by the FX tests.
        $GLOBALS['__twoinc_test_currency'] = 'GBP';
        $gateway = self::fxGateway(null, [new WP_Error()], [
            'surcharge_type' => 'fixed',
            'surcharge_grid' => [30 => ['fixed' => '10']],
        ]);
        TinyAssert::same(null, WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30));
        unset($GLOBALS['__twoinc_test_currency']);
        unset($GLOBALS['test_home_url']);
    }

    private static function testBuyerFeeShareRounding(): void
    {
        $base = ['surcharge_type' => 'percentage', 'surcharge_grid' => [30 => ['percentage' => '2']]];
        $expectBase = ['percentage' => 2.0, 'surcharge_basis' => 'buyer_pays'];

        // up/down/standard map to the API enum; step rides as a float
        foreach ([['up', '1.00', 1.0, 'UP'], ['down', '0.50', 0.5, 'DOWN'], ['standard', '5.00', 5.0, 'STANDARD']] as $c) {
            $gateway = self::termsGateway($base + ['surcharge_rounding_basis' => $c[0], 'surcharge_rounding_step' => $c[1]]);
            TinyAssert::same(
                $expectBase + ['rounding' => ['step' => $c[2], 'basis' => $c[3]]],
                WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30)
            );
        }

        // none / step<=0 / negative / unset / unmapped / empty basis → no rounding block
        foreach ([['none', '1.00'], ['up', '0'], ['up', '-1.00'], ['up', ''], ['garbage', '1.00'], ['', '1.00']] as $c) {
            $gateway = self::termsGateway($base + ['surcharge_rounding_basis' => $c[0], 'surcharge_rounding_step' => $c[1]]);
            TinyAssert::same($expectBase, WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30));
        }

        // rounding is IGNORED for fixed-only (no percentage component, mirrors Magento $hasPercentage gate)
        $gateway = self::termsGateway([
            'surcharge_type' => 'fixed',
            'surcharge_grid' => [30 => ['fixed' => '10']],
            'surcharge_rounding_basis' => 'up',
            'surcharge_rounding_step' => '1.00',
        ]);
        TinyAssert::same(
            ['percentage' => 0.0, 'surcharge_basis' => 'buyer_pays', 'surcharge' => 10.0],
            WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30)
        );

        // rounding rides alongside reference_terms (differential)
        $gateway = self::termsGateway($base + [
            'payment_terms_days' => ['14', '60'],
            'surcharge_differential' => '1',
            'surcharge_rounding_basis' => 'standard',
            'surcharge_rounding_step' => '0.50',
        ]);
        TinyAssert::same(
            $expectBase + [
                'rounding' => ['step' => 0.5, 'basis' => 'STANDARD'],
                'reference_terms' => ['type' => 'NET_TERMS', 'duration_days' => 14],
            ],
            WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30)
        );

        // type none: no block at all, rounding ignored
        $gateway = self::termsGateway([
            'surcharge_type' => 'none',
            'surcharge_rounding_basis' => 'up',
            'surcharge_rounding_step' => '1.00',
        ]);
        TinyAssert::same(null, WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30));
    }

    private static function testRoundingStepOptionsCanonicalAndNarrowed(): void
    {
        $method = new ReflectionMethod(WC_Twoinc::class, 'get_rounding_step_options');
        $method->setAccessible(true);
        $gateway = self::gateway();

        // Default brand: all five steps, canonical two-decimal, ascending
        TinyAssert::same(
            ['0.10' => '0.10', '0.50' => '0.50', '1.00' => '1.00', '5.00' => '5.00', '10.00' => '10.00'],
            $method->invoke($gateway)
        );

        // Overlay narrows + reorders; invalid entries (<=0, non-numeric) are
        // skipped, not fatal — fixture declares [1.00, 0.50, 0, -2, 'x']
        self::useTestbrand();
        WC_Twoinc_Brand::reset();
        TinyAssert::same(
            ['0.50' => '0.50', '1.00' => '1.00'],
            $method->invoke($gateway)
        );
    }

    private static function testRoundingStepValidationEnforcesBrandOptions(): void
    {
        $gateway = self::gateway();
        // Empty = no rounding, always allowed.
        TinyAssert::same('', $gateway->validate_surcharge_rounding_step_field('surcharge_rounding_step', ''));
        // A step the brand offers passes through unchanged.
        TinyAssert::same('1.00', $gateway->validate_surcharge_rounding_step_field('surcharge_rounding_step', '1.00'));
        // A value the brand does not offer is rejected, so the option-list
        // narrowing is enforced, not merely cosmetic.
        $threw = false;
        try {
            $gateway->validate_surcharge_rounding_step_field('surcharge_rounding_step', '3.33');
        } catch (Exception $e) {
            $threw = true;
        }
        TinyAssert::true($threw);
    }

    private static function testSurchargeGridValidationNormalisesAndRejects(): void
    {
        $gateway = self::gateway();
        // The Cap column is only live alongside a percentage, and the check
        // reads the POSTED type because type and grid are saved together.
        $gateway->test_post_data = [$gateway->get_field_key('surcharge_type') => 'fixed_and_percentage'];

        // Comma decimals normalise to dots; empty cells drop; blank rows omit;
        // non-positive term keys are skipped.
        $clean = $gateway->validate_two_surcharge_grid_field('surcharge_grid', [
            '30' => ['fixed' => '10,50', 'percentage' => '2.5', 'limit' => ''],
            '60' => ['fixed' => '', 'percentage' => '', 'limit' => ''],
            '0'  => ['fixed' => '5'],
        ]);
        TinyAssert::same([30 => ['fixed' => '10.50', 'percentage' => '2.5']], $clean);

        $threw = false;
        try {
            $gateway->validate_two_surcharge_grid_field('surcharge_grid', [30 => ['fixed' => '-1']]);
        } catch (Exception $e) {
            $threw = true;
        }
        TinyAssert::true($threw);

        $threw = false;
        try {
            $gateway->validate_two_surcharge_grid_field('surcharge_grid', [30 => ['percentage' => '150']]);
        } catch (Exception $e) {
            $threw = true;
        }
        TinyAssert::true($threw);

        // A cap of exactly 0 is rejected (TWO-25289) — it bounds the whole
        // fee line, so it silently wipes the fixed fee too, and the intent
        // it is mistaken for is expressible with 0% and 0 fixed instead.
        $threw = false;
        $message = '';
        try {
            $gateway->validate_two_surcharge_grid_field('surcharge_grid', [30 => ['percentage' => '2.5', 'limit' => '0']]);
        } catch (Exception $e) {
            $threw = true;
            $message = $e->getMessage();
        }
        TinyAssert::true($threw, 'a cap of 0 must be rejected');
        TinyAssert::true(strpos($message, 'cannot be 0') !== false, 'the error must say a cap of 0 is the problem');
        // '0.00' and '0,00' are the same value typed differently and are
        // rejected the same way — a decimal-formatted zero must not slip past.
        foreach (['0.00', '0,00', '00'] as $zero) {
            $threw = false;
            try {
                $gateway->validate_two_surcharge_grid_field('surcharge_grid', [30 => ['limit' => $zero]]);
            } catch (Exception $e) {
                $threw = true;
            }
            TinyAssert::true($threw, sprintf('a cap typed as "%s" must be rejected', $zero));
        }

        // A SUB-CENT cap is rejected too: it is rounded to 2dp before it goes
        // on the wire, so 0.001 would pass an exact-zero check and then arrive
        // as a hard cap of 0.00 — the outcome being refused, one step later.
        foreach (['0.001', '0.004', '0,004'] as $subcent) {
            $threw = false;
            try {
                $gateway->validate_two_surcharge_grid_field('surcharge_grid', [30 => ['limit' => $subcent]]);
            } catch (Exception $e) {
                $threw = true;
            }
            TinyAssert::true($threw, sprintf('a sub-cent cap of "%s" must be rejected', $subcent));
        }
        // 0.005 rounds UP to 0.01, so it survives — the boundary is where the
        // rounding lands, not an arbitrary threshold.
        TinyAssert::same(
            [30 => ['limit' => '0.005']],
            $gateway->validate_two_surcharge_grid_field('surcharge_grid', [30 => ['limit' => '0.005']]),
            'a cap that rounds UP to 0.01 must survive'
        );

        // An EMPTY cap stays valid and still means "no cap" — absence and
        // zero are different values and only the explicit zero is refused.
        // A zero PERCENTAGE and a zero FIXED fee also stay valid: that pair
        // is exactly what the rejection message tells the merchant to use.
        TinyAssert::same(
            [30 => ['fixed' => '0', 'percentage' => '0']],
            $gateway->validate_two_surcharge_grid_field('surcharge_grid', [
                30 => ['fixed' => '0', 'percentage' => '0', 'limit' => ''],
            ]),
            'zero percentage + zero fixed with an empty cap is the sanctioned "no fee" row'
        );

        TinyAssert::same([], $gateway->validate_two_surcharge_grid_field('surcharge_grid', ''));

        // The Cap column is HIDDEN for a type without a percentage, but a
        // hidden input still posts, so a cap stored while the type was
        // percentage keeps arriving. Refusing it would fail the whole save
        // over a cell the merchant can neither see nor clear, so the zero rule
        // is skipped while the column is hidden — for every such type,
        // 'none' included, because disabling surcharges is a normal save.
        foreach (['fixed', 'none'] as $type_without_percentage) {
            $hidden = self::gateway();
            $hidden->test_post_data = [$hidden->get_field_key('surcharge_type') => $type_without_percentage];
            TinyAssert::same(
                [30 => ['fixed' => '5', 'limit' => '0']],
                $hidden->validate_two_surcharge_grid_field('surcharge_grid', [
                    30 => ['fixed' => '5', 'percentage' => '', 'limit' => '0'],
                ]),
                sprintf('a legacy zero cap must never block a "%s" save', $type_without_percentage)
            );
            // SKIPPED, not dropped. A valid cap must survive a round trip
            // through a type that hides the column, exactly as the equally
            // inapplicable percentage cell does — otherwise disabling and
            // re-enabling surcharges silently discards every configured cap.
            TinyAssert::same(
                [30 => ['percentage' => '2.5', 'limit' => '50']],
                $hidden->validate_two_surcharge_grid_field('surcharge_grid', [
                    30 => ['percentage' => '2.5', 'limit' => '50'],
                ]),
                sprintf('a valid cap must survive a "%s" save, not be discarded', $type_without_percentage)
            );
        }
    }

    /**
     * TWO-25289. Two defects in one flow, both invisible from a validator
     * called in isolation, so this test drives the REAL WooCommerce save
     * loop (process_admin_options) and the REAL settings render
     * (admin_options).
     *
     * 1. The refusal was SILENT. WooCommerce records a throwing validator's
     *    message with WC_Settings_API::add_error, then re-instantiates every
     *    gateway before the settings page renders — so that bucket belongs to
     *    an object that no longer exists, and a gateway calling
     *    display_errors() on itself prints nothing. A merchant who typed a
     *    cap of 0 saw the grid edit revert under a success notice.
     *
     * 2. The save was PARTIAL. Core skips only the field that threw, so
     *    refusing the grid still saved surcharge_type: switching a shop with
     *    a stored zero from none to percentage enabled surcharges and
     *    rejected the grid, leaving the shop live at a cap of 0 — which
     *    clamps the whole fee line to nothing.
     */
    private static function testSurchargeRefusalIsVisibleAndNothingPartiallySaves(): void
    {
        $gateway = self::gateway();
        $gateway->init_form_fields();
        $option_key = $gateway->get_option_key();
        // The state a pre-TWO-25289 grid could legitimately have saved:
        // surcharges off, and a cap of 0 sitting on an offered term.
        $GLOBALS['__twoinc_test_options'][$option_key] = [
            'surcharge_type' => 'none',
            'surcharge_tax_treatment' => 'standard',
            'payment_terms_days' => ['30'],
            'surcharge_grid' => [30 => ['percentage' => '2.5', 'limit' => '0']],
        ];
        // The merchant switches the method to percentage. The grid row posts
        // the stored zero straight back, because that is what is in the cell.
        $gateway->test_post_data = [
            $gateway->get_field_key('surcharge_type') => 'percentage',
            $gateway->get_field_key('surcharge_tax_treatment') => 'standard',
            $gateway->get_field_key('payment_terms_days') => ['30'],
            $gateway->get_field_key('surcharge_grid') => [
                30 => ['fixed' => '', 'percentage' => '2.5', 'limit' => '0'],
            ],
        ];
        $gateway->process_admin_options();
        $saved = get_option($option_key, []);

        // Neither field lands. Before the fix surcharge_type was 'percentage'
        // here while the grid still held the zero — surcharges live, fee
        // clamped to nothing, nobody told.
        TinyAssert::same('none', $saved['surcharge_type'], 'enabling must not survive a refused grid');
        TinyAssert::same(
            [30 => ['percentage' => '2.5', 'limit' => '0']],
            $saved['surcharge_grid'],
            'the refused grid must keep its stored value, not a half-applied edit'
        );

        // Both refusals were recorded, and BOTH name the cap of 0 rather than
        // some generic failure — the merchant has to know which cell to fix.
        $errors = implode("\n", $gateway->get_errors());
        TinyAssert::true(strpos($errors, 'cannot be 0') !== false, 'the grid must refuse the cap of 0');
        TinyAssert::true(
            strpos($errors, 'before enabling a percentage surcharge') !== false,
            'the type field must refuse the enable for the same reason'
        );

        // And the refusal is now VISIBLE, in the only bucket that outlives the save: the object
        // that would render display_errors() is a different one, constructed after the save action,
        // and it holds no errors of its own. WC_Admin_Settings' bucket is static and reaches the
        // page, where show_messages() prints errors INSTEAD of core's success notice.
        $rendered = self::gateway();
        $rendered->init_form_fields();
        TinyAssert::same([], $rendered->get_errors(), 'the instance that renders the page holds no error of its own');
        $surfaced = implode("\n", $GLOBALS['__twoinc_test_admin_errors']);
        TinyAssert::true(strpos($surfaced, 'cannot be 0') !== false, 'the cap refusal must reach the settings-page notice');
        TinyAssert::true(
            strpos($surfaced, 'before enabling a percentage surcharge') !== false,
            'the type refusal must reach it too'
        );

        // A save with nothing to refuse adds no error, so nothing suppresses the success notice.
        $GLOBALS['__twoinc_test_admin_errors'] = [];
        $clean = self::gateway();
        $clean->init_form_fields();
        $clean->init_settings();
        $clean->test_post_data = [
            $clean->get_field_key('surcharge_type') => 'none',
            $clean->get_field_key('payment_terms_days') => ['30'],
        ];
        $clean->process_admin_options();
        TinyAssert::same([], $GLOBALS['__twoinc_test_admin_errors'], 'a save with nothing to refuse must stay silent');
    }

    /**
     * An invalid surcharge figure was refused correctly and reported
     * nowhere: the save recorded the reason with WC_Settings_API::add_error,
     * and WooCommerce then re-instantiated every gateway before rendering the
     * settings page, so the bucket holding it belonged to an object that no
     * longer existed. The merchant read "Your settings have been saved" over a
     * cell that had reverted.
     *
     * Drives the real save loop and asserts the bucket that OUTLIVES it, since
     * that is the only one the page can print. It is also the bucket whose
     * contents suppress core's success notice, so one assertion covers both
     * halves of the report.
     */
    private static function testAnInvalidSurchargeFigureNamesItselfInTheSurvivingNoticeBucket(): void
    {
        // [posted cell, posted value, the phrase the refusal must carry, why].
        $cases = [
            ['limit', '0', 'cannot be 0', 'a cap of zero clamps the whole fee line to nothing'],
            ['limit', '-1', 'must be a non-negative number', 'a negative cap is not a number a cap can take'],
            ['limit', 'abc', 'must be a non-negative number', 'text in a numeric cell is not a cap'],
            ['percentage', '-1', 'must be a non-negative number', 'a negative percentage would credit the buyer'],
            ['percentage', 'abc', 'must be a non-negative number', 'text in a numeric cell is not a percentage'],
            ['percentage', '101', 'must be between 0 and 100', 'a percentage over 100 charges more than the basket'],
        ];

        foreach ($cases as [$column, $posted, $phrase, $description]) {
            self::reset();
            $gateway = self::gateway();
            $gateway->init_form_fields();
            $option_key = $gateway->get_option_key();
            $GLOBALS['__twoinc_test_options'][$option_key] = [
                'surcharge_type' => 'percentage',
                'surcharge_tax_treatment' => 'standard',
                'payment_terms_days' => ['30'],
                'surcharge_grid' => [30 => ['percentage' => '50', 'limit' => '10']],
            ];
            $gateway->init_settings();
            $row = ['fixed' => '', 'percentage' => '50', 'limit' => '10'];
            $row[$column] = $posted;
            $gateway->test_post_data = [
                $gateway->get_field_key('surcharge_type') => 'percentage',
                $gateway->get_field_key('surcharge_tax_treatment') => 'standard',
                $gateway->get_field_key('payment_terms_days') => ['30'],
                $gateway->get_field_key('surcharge_grid') => [30 => $row],
            ];

            $gateway->process_admin_options();

            // The invalid figure never lands — the report's own finding, kept asserted here so a
            // notice fix cannot be mistaken for a validation fix.
            $saved = get_option($option_key, []);
            TinyAssert::same(
                [30 => ['percentage' => '50', 'limit' => '10']],
                $saved['surcharge_grid'],
                $description . ': the stored grid must stand'
            );

            // And the reason reaches the page, in the bucket that survives the save. The gateway
            // the page renders is constructed after it and holds nothing.
            $surfaced = implode("\n", $GLOBALS['__twoinc_test_admin_errors']);
            TinyAssert::true(
                strpos($surfaced, $phrase) !== false,
                $description . ": the refusal must say why [$surfaced]"
            );
            TinyAssert::true(
                strpos($surfaced, '30-day') !== false,
                $description . ': and name the term whose cell to correct'
            );
            $rendered = self::gateway();
            $rendered->init_form_fields();
            TinyAssert::same([], $rendered->get_errors(), $description . ': the rendering instance holds no error of its own');
        }
    }

    /**
     * Unticking every payment term reported success, put the previous
     * selection back, and changed the stored default term to Automatic —
     * because WooCommerce skips only the field that threw, so the refused term
     * list was preserved while default_payment_term was recomputed from the
     * empty selection that had just been rejected and written.
     */
    private static function testAnEmptyTermSelectionIsRefusedAndTheDefaultTermStands(): void
    {
        // [posted term selection, posted custom term, the default that must stand, why].
        $cases = [
            [null, '', '30', 'unticking every term posts no group at all'],
            [[], '', '30', 'an empty group is the same decision'],
            [['30'], '', '30', 'a selection that still holds the default is untouched'],
            [['60'], '', '', 'dropping the default term itself does hand the choice back to Automatic'],
        ];

        foreach ($cases as [$posted_terms, $custom, $expected_default, $description]) {
            self::reset();
            $gateway = self::gateway();
            $gateway->init_form_fields();
            $option_key = $gateway->get_option_key();
            $GLOBALS['__twoinc_test_options'][$option_key] = [
                'payment_terms_days' => ['14', '30', '60', '90'],
                'default_payment_term' => '30',
                'payment_terms_custom_days' => '',
            ];
            $gateway->init_settings();
            $post = [
                $gateway->get_field_key('default_payment_term') => '30',
                $gateway->get_field_key('payment_terms_custom_days') => $custom,
            ];
            if ($posted_terms !== null) {
                $post[$gateway->get_field_key('payment_terms_days')] = $posted_terms;
            }
            $gateway->test_post_data = $post;
            $_POST = $post;

            $gateway->process_admin_options();
            $saved = get_option($option_key, []);
            $_POST = [];

            TinyAssert::same(
                $expected_default,
                $saved['default_payment_term'] ?? null,
                $description . ': the stored default term'
            );

            $refused = $expected_default === '30' && ($posted_terms === null || $posted_terms === []);
            if ($refused) {
                // Nothing about the selection moved, and the merchant is told which choice to make.
                TinyAssert::same(
                    ['14', '30', '60', '90'],
                    $saved['payment_terms_days'],
                    $description . ': the refused selection keeps its stored value'
                );
                TinyAssert::true(
                    strpos(implode("\n", $GLOBALS['__twoinc_test_admin_errors']), 'Select at least one payment term') !== false,
                    $description . ': the empty selection must be refused out loud'
                );
            } else {
                TinyAssert::same([], $GLOBALS['__twoinc_test_admin_errors'], $description . ': nothing to refuse');
            }
        }
    }

    /**
     * The mitigation that keeps the symmetric refusal from becoming a dead
     * end. A rendered row always posts its three inputs, so a stored zero on
     * a row that was NOT rendered is absent from the POST — and refusing over
     * a cell the merchant can neither see nor clear would lock them out of
     * enabling surcharges entirely. It surfaces instead when the term comes
     * back into view, which is where the grid's own rule fires with the row
     * on screen. Same principle as the grid validator's preservation loop.
     */
    private static function testZeroCapOnAnUnrenderedRowDoesNotBlockEnabling(): void
    {
        $gateway = self::gateway();
        $gateway->test_post_data = [
            $gateway->get_field_key('surcharge_tax_treatment') => 'standard',
            // Only the 30-day row was on the form, and its cap is fine. The
            // stored zero lives on 60, whose row was never rendered.
            $gateway->get_field_key('surcharge_grid') => [
                30 => ['fixed' => '', 'percentage' => '2.5', 'limit' => ''],
            ],
        ];
        TinyAssert::same(
            'percentage',
            $gateway->validate_surcharge_type_field('surcharge_type', 'percentage'),
            'an unrendered legacy zero must not block enabling'
        );

        // No grid in the POST at all (no rows rendered) is the same case.
        $gateway = self::gateway();
        $gateway->test_post_data = [
            $gateway->get_field_key('surcharge_tax_treatment') => 'standard',
        ];
        TinyAssert::same(
            'percentage',
            $gateway->validate_surcharge_type_field('surcharge_type', 'percentage')
        );
    }

    /**
     * The escape hatch. A cap is inert without a percentage, so only the
     * percentage-bearing methods can be blocked by one — otherwise a shop
     * that had somehow reached the refused state could not turn surcharges
     * OFF to get out of it.
     */
    private static function testDisablingSurchargesIsNeverBlockedByAZeroCap(): void
    {
        foreach (['none', 'fixed'] as $type_without_percentage) {
            $gateway = self::gateway();
            $gateway->test_post_data = [
                $gateway->get_field_key('surcharge_tax_treatment') => 'standard',
                $gateway->get_field_key('surcharge_grid') => [
                    30 => ['fixed' => '5', 'percentage' => '', 'limit' => '0'],
                ],
            ];
            TinyAssert::same(
                $type_without_percentage,
                $gateway->validate_surcharge_type_field('surcharge_type', $type_without_percentage),
                sprintf('a zero cap must never block a "%s" save', $type_without_percentage)
            );
        }

        // A cap that is NOT zero never blocks anything, and neither does an
        // empty one — absence is the legitimate "no cap".
        foreach (['50', '0.01', ''] as $fine) {
            $gateway = self::gateway();
            $gateway->test_post_data = [
                $gateway->get_field_key('surcharge_tax_treatment') => 'standard',
                $gateway->get_field_key('surcharge_grid') => [
                    30 => ['percentage' => '2.5', 'limit' => $fine],
                ],
            ];
            TinyAssert::same(
                'fixed_and_percentage',
                $gateway->validate_surcharge_type_field('surcharge_type', 'fixed_and_percentage'),
                sprintf('a cap of "%s" must not block enabling', $fine)
            );
        }

        // A SUB-CENT cap does block: it rounds to 0.00 on the wire, so it is
        // the refused value spelled differently, and the two fields must
        // agree about that.
        $gateway = self::gateway();
        $gateway->test_post_data = [
            $gateway->get_field_key('surcharge_tax_treatment') => 'standard',
            $gateway->get_field_key('surcharge_grid') => [
                30 => ['percentage' => '2.5', 'limit' => '0,004'],
            ],
        ];
        $threw = false;
        try {
            $gateway->validate_surcharge_type_field('surcharge_type', 'percentage');
        } catch (Exception $e) {
            $threw = true;
        }
        TinyAssert::true($threw, 'a sub-cent cap must block enabling, as it blocks the grid');
    }

    /**
     * A method outside the known set is refused on save, so a
     * crafted POST cannot store one for the runtime to trip over.
     */
    private static function testUnrecognisedSurchargeMethodIsRefusedOnSave(): void
    {
        $cases = [
            ['wat', 'wat', 'a crafted POST of a method that does not exist'],
            ['PERCENTAGE', 'PERCENTAGE', 'the right method in the wrong case'],
            ['0', '0', 'a falsy value a truthiness check would have read as unset'],
            ['percentage_and_fixed', 'percentage_and_fixed', 'a plausible-looking method that does not exist'],
            [['percentage'], 'array', 'a tampered field[]= submission, named not flattened'],
            [false, 'false', 'a posted boolean casts to \'\' but is not a blank submission'],
            [0, '0', 'a posted int is not a blank submission either'],
            [null, null, 'an absent field persists as the explicit default'],
            ['', null, 'a blank submission persists as the explicit default'],
            ['none', null, 'the known set still saves'],
            ['fixed', null, 'the known set still saves'],
        ];
        foreach ($cases as [$posted, $named, $case]) {
            $gateway = self::gateway();
            $gateway->test_post_data = [
                $gateway->get_field_key('surcharge_tax_treatment') => 'standard',
            ];
            $error = null;
            $saved = null;
            try {
                $saved = $gateway->validate_surcharge_type_field('surcharge_type', $posted);
            } catch (Exception $e) {
                $error = $e->getMessage();
            }
            if ($named === null) {
                // Accepted rows must not throw AT ALL, and must persist a value
                // the known set names — never the '' the field used to store.
                TinyAssert::same(null, $error, 'must not throw: ' . $case);
                TinyAssert::true(
                    in_array($saved, WC_Twoinc_Payment_Terms::KNOWN_SURCHARGE_TYPES, true),
                    'persists a known method: ' . $case
                );
                continue;
            }
            TinyAssert::true(
                $error !== null && strpos($error, 'Unrecognised surcharge method') !== false,
                'must be refused: ' . $case
            );
            TinyAssert::true(strpos($error, $named) !== false, 'the refusal names the value: ' . $case);
        }
    }

    /**
     * The availability gate, the cart-fee hook and the checkout bootstrap
     * all run on every render, so a corrupt stored method withdraws/zeroes Two
     * only — never fatals the page — and is logged once.
     */
    private static function testUnrecognisedSurchargeMethodWithdrawsTwoOnly(): void
    {
        foreach (['wat', 'PERCENTAGE', '0'] as $stored) {
            $gateway = self::termsGateway(['surcharge_type' => $stored]);
            WC_Twoinc_Payment_Terms::reset_fee_cache();
            $GLOBALS['__twoinc_test_logs'] = [];

            // The availability gate's own input: unquotable, so Two is withdrawn.
            TinyAssert::same(
                true,
                WC_Twoinc_Payment_Terms::surcharge_currency_unquotable($gateway),
                sprintf('"%s" withdraws Two from the gate', $stored)
            );

            // The cart-fee hook and the checkout bootstrap both read this.
            TinyAssert::same(
                null,
                WC_Twoinc_Payment_Terms::surcharge_settings_or_null($gateway),
                sprintf('"%s" yields no settings rather than raising', $stored)
            );

            // A chip quote runs through the wc-ajax handler: no fee, no fatal.
            TinyAssert::same(
                null,
                WC_Twoinc_Payment_Terms::fetch_term_fee($gateway, 30, 1000.0, 'NO'),
                sprintf('"%s" yields no chip quote rather than 500 HTML', $stored)
            );

            // Three reads across three call sites, one line in the log.
            $refusals = array_values(array_filter($GLOBALS['__twoinc_test_logs'], function ($entry) use ($stored) {
                return $entry['level'] === 'error'
                    && strpos($entry['message'], 'Unrecognised stored surcharge method') !== false
                    && strpos($entry['message'], $stored) !== false;
            }));
            TinyAssert::same(1, count($refusals), sprintf('"%s" reported exactly once', $stored));
        }

        // Keyed by value, not a bare flag: a SECOND distinct bad method in the
        // same request must still be reported.
        WC_Twoinc_Payment_Terms::reset_fee_cache();
        $GLOBALS['__twoinc_test_logs'] = [];
        foreach (['first_bad', 'second_bad'] as $stored) {
            WC_Twoinc_Payment_Terms::surcharge_settings_or_null(
                self::termsGateway(['surcharge_type' => $stored])
            );
        }
        $reported = array_values(array_filter($GLOBALS['__twoinc_test_logs'], function ($entry) {
            return strpos($entry['message'], 'Unrecognised stored surcharge method') !== false;
        }));
        TinyAssert::same(2, count($reported), 'a second distinct bad method still reports');

        // Keyed on TYPE, not message: a reworded or translated refusal must
        // still take the quiet path rather than becoming an error line.
        WC_Twoinc_Payment_Terms::reset_fee_cache();
        $GLOBALS['__twoinc_test_logs'] = [];
        $reworded = new class extends WC_Payment_Gateway {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_option($key, $empty_value = null)
            {
                if ($key === 'surcharge_grid') {
                    throw new WC_Twoinc_Surcharge_Method_Exception('totally different wording');
                }
                return $key === 'surcharge_type' ? 'percentage' : '';
            }
        };
        TinyAssert::same(
            null,
            WC_Twoinc_Payment_Terms::surcharge_settings_or_null($reworded),
            'a reworded refusal still yields no settings'
        );
        $quiet = array_filter($GLOBALS['__twoinc_test_logs'], function ($entry) {
            return strpos($entry['message'], 'Surcharge settings unavailable') !== false;
        });
        TinyAssert::same(0, count($quiet), 'a reworded refusal must not become an error line');

        // A failure that is NOT the self-reporting refusal must still be logged.
        WC_Twoinc_Payment_Terms::reset_fee_cache();
        $GLOBALS['__twoinc_test_logs'] = [];
        $exploding = new class extends WC_Payment_Gateway {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_option($key, $empty_value = null)
            {
                if ($key === 'surcharge_grid') {
                    throw new Exception('exploding option store');
                }
                return $key === 'surcharge_type' ? 'percentage' : '';
            }
        };
        TinyAssert::same(
            null,
            WC_Twoinc_Payment_Terms::surcharge_settings_or_null($exploding),
            'an unexpected failure still yields no settings'
        );
        $unexpected = array_values(array_filter($GLOBALS['__twoinc_test_logs'], function ($entry) {
            return $entry['level'] === 'error'
                && strpos($entry['message'], 'exploding option store') !== false;
        }));
        TinyAssert::same(1, count($unexpected), 'an unexpected failure must not vanish silently');

        // Through the real gate, in both contexts: an admin-created order is
        // judged as thoroughly as a buyer-placed one, and only Two is dropped.
        $gateForType = static function (string $stored, bool $admin): array {
            $gateway = new class ($stored) extends WC_Twoinc {
                private $stored;

                public function __construct($stored)
                {
                    $this->id = WC_Twoinc_Brand::get('gateway_id');
                    $this->stored = $stored;
                }

                public function get_option($key, $empty_value = null)
                {
                    return $key === 'surcharge_type' ? $this->stored : ($empty_value ?? '');
                }

                public function get_platform_minimum_order()
                {
                    return null;
                }

                public function get_supported_buyer_countries()
                {
                    return null;
                }

                public function get_merchant_available_terms(bool $refresh = false): array
                {
                    return [14, 30, 60, 90];
                }
            };
            WC_Twoinc_Payment_Terms::reset_fee_cache();
            $GLOBALS['__twoinc_test_is_admin'] = $admin;
            $result = $gateway->apply_brand_availability_gate(
                ['other_gateway' => 'kept', $gateway->id => 'dropped']
            );
            unset($GLOBALS['__twoinc_test_is_admin']);

            return $result;
        };
        TinyAssert::same(
            ['other_gateway' => 'kept'],
            $gateForType('wat', false),
            'only Two is withdrawn on the front end'
        );
        TinyAssert::same(
            ['other_gateway' => 'kept'],
            $gateForType('wat', true),
            'an admin-created order is judged too'
        );
        TinyAssert::same(
            ['other_gateway' => 'kept', WC_Twoinc_Brand::get('gateway_id') => 'dropped'],
            $gateForType('none', true),
            'a known method leaves an admin order alone'
        );
    }

    /**
     * The runtime read raises instead of pricing the order at 0%
     * under a method nothing understands. Unset still means none.
     */
    private static function testUnrecognisedSurchargeMethodIsRefusedAtRuntime(): void
    {
        $cases = [
            ['wat', true, 'junk from a direct DB edit or an import'],
            ['PERCENTAGE', true, 'the right method in the wrong case'],
            ['0', true, 'a falsy value a truthiness check would have read as unset'],
            ['', false, 'the never-saved field reads as none'],
            ['none', false, 'explicitly disabled'],
            ['fixed_and_percentage', false, 'a known method'],
        ];
        foreach ($cases as [$stored, $refused, $case]) {
            $error = null;
            try {
                WC_Twoinc_Payment_Terms::get_surcharge_settings(self::termsGateway(['surcharge_type' => $stored]));
            } catch (Exception $e) {
                $error = $e->getMessage();
            }
            if (!$refused) {
                TinyAssert::same(null, $error, 'must not throw: ' . $case);
                continue;
            }
            // Internal, never rendered: every caller swallows it, and the
            // merchant's stored value belongs in the log, not the message.
            TinyAssert::same('Unrecognised stored surcharge method', $error, $case);
            TinyAssert::true(strpos($error, $stored) === false, 'no stored value in the message: ' . $case);
            foreach (WC_Twoinc_Payment_Terms::KNOWN_SURCHARGE_TYPES as $known) {
                TinyAssert::true(strpos($error, $known) === false, 'no enum keys in the message: ' . $case);
            }
        }
    }

    private static function testSurchargeGridEnforcesMerchantFixedCap(): void
    {
        $limit_option = WC_Twoinc_Brand::prefixed_name('merchant_surcharge_limit');
        $GLOBALS['__twoinc_test_options'][$limit_option] = json_encode(['amount' => 25.0, 'currency' => 'EUR']);
        $GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on')] = time();
        $gateway = self::gateway();
        // A percentage-bearing type, so the Cap column is live and the `limit`
        // assertions below exercise the rule rather than the drop path.
        $gateway->test_post_data = [$gateway->get_field_key('surcharge_type') => 'fixed_and_percentage'];

        // At the cap: allowed
        $clean = $gateway->validate_two_surcharge_grid_field('surcharge_grid', [30 => ['fixed' => '25']]);
        TinyAssert::same([30 => ['fixed' => '25']], $clean);

        // Above the cap: rejected, message names the cap
        $message = '';
        try {
            $gateway->validate_two_surcharge_grid_field('surcharge_grid', [30 => ['fixed' => '25.01']]);
        } catch (Exception $e) {
            $message = $e->getMessage();
        }
        TinyAssert::true(strpos($message, 'EUR 25') !== false, "cap message missing, got: $message");

        // Locale comma input is normalised BEFORE the cap check — '25,01'
        // is 25.01 over a 25 cap, not a string that dodges the comparison.
        $message = '';
        try {
            $gateway->validate_two_surcharge_grid_field('surcharge_grid', [30 => ['fixed' => '25,01']]);
        } catch (Exception $e) {
            $message = $e->getMessage();
        }
        TinyAssert::true(strpos($message, 'EUR 25') !== false, "comma-locale cap message missing, got: $message");

        // The cap binds the fixed column only — percentage and per-order
        // limit columns are governed by their own rules.
        $clean = $gateway->validate_two_surcharge_grid_field('surcharge_grid', [30 => ['percentage' => '90', 'limit' => '100']]);
        TinyAssert::same([30 => ['percentage' => '90', 'limit' => '100']], $clean);

        // Store currency differs from the cap's: Woo does no FX conversion,
        // so the cap is skipped here (the backend still enforces).
        $GLOBALS['__twoinc_test_store_currency'] = 'NOK';
        $clean = $gateway->validate_two_surcharge_grid_field('surcharge_grid', [30 => ['fixed' => '9999']]);
        TinyAssert::same([30 => ['fixed' => '9999']], $clean);
        unset($GLOBALS['__twoinc_test_store_currency']);

        // Only the ACTIVE currency diverges (multicurrency admin session).
        // The posted amounts are still store-denominated, so the cap binds
        // exactly as it does in a single-currency session (TWO-25268).
        $GLOBALS['__twoinc_test_currency'] = 'NOK';
        $message = '';
        try {
            $gateway->validate_two_surcharge_grid_field('surcharge_grid', [30 => ['fixed' => '9999']]);
        } catch (Exception $e) {
            $message = $e->getMessage();
        }
        TinyAssert::true(
            strpos($message, 'EUR 25') !== false,
            "the cap must not be skipped when only the active currency differs, got: $message"
        );
        unset($GLOBALS['__twoinc_test_currency']);
        unset($GLOBALS['test_home_url']);

        // No cap configured: behaviour unchanged
        unset($GLOBALS['__twoinc_test_options'][$limit_option]);
        $clean = $gateway->validate_two_surcharge_grid_field('surcharge_grid', [30 => ['fixed' => '9999']]);
        TinyAssert::same([30 => ['fixed' => '9999']], $clean);
    }

    private static function testSurchargeCapZeroAmountFromApiMeansNoLimit(): void
    {
        // A zero-amount cap record from the API means "no limit", not
        // "nothing may be charged": it caches the no-limit marker, so no
        // enforcement and no Max sentence downstream.
        $gateway = new class () extends WC_Twoinc {
            public $options = ['api_key' => 'key', 'merchant_id' => 'mid'];
            public $responses = [];

            public function __construct()
            {
            }

            public function get_merchant_id()
            {
                return 'mid';
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function update_option($key, $value = '')
            {
                $this->options[$key] = $value;
                return true;
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                return array_shift($this->responses);
            }
        };
        $gateway->responses[] = ['response' => ['code' => 200], 'body' => json_encode([
            'surcharge_limit_amount' => 0,
            'surcharge_limit_currency' => 'eur',
        ])];

        TinyAssert::same(null, $gateway->get_merchant_surcharge_limit());
        // The no-limit outcome is cached as the empty marker...
        TinyAssert::same('', $GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_surcharge_limit')]);
        // ...and save-validation applies no cap.
        $clean = $gateway->validate_two_surcharge_grid_field('surcharge_grid', [30 => ['fixed' => '9999']]);
        TinyAssert::same([30 => ['fixed' => '9999']], $clean);
    }

    /** A fixed fee is judged against the live cap, not a day-old cache; a save without one costs no fetch. */
    private static function testSurchargeCapSaveValidatesAgainstLiveRecord(): void
    {
        // posted grid, cap the API now returns, expected refusal, expected record fetches
        $cases = [
            [[30 => ['fixed' => '20']], 10, true, 1, 'a fixed fee over the live cap is refused although under the cached one'],
            [[30 => ['fixed' => '20']], 25, false, 1, 'a fixed fee under the live cap is accepted'],
            [[30 => ['percentage' => '5']], 10, false, 0, 'a save without a fixed fee does not fetch'],
            [[30 => ['fixed' => '']], 10, false, 0, 'a blank fixed cell does not fetch'],
        ];

        foreach ($cases as $case) {
            list($grid, $live_cap, $expect_refusal, $expected_fetches, $description) = $case;
            $gateway = new class () extends WC_Twoinc {
                public $options = ['api_key' => 'key', 'merchant_id' => 'mid', 'surcharge_type' => 'fixed'];
                public $responses = [];
                public $calls = 0;

                public function __construct()
                {
                }

                public function get_merchant_id()
                {
                    return 'mid';
                }

                public function get_option($key, $empty_value = null)
                {
                    return $this->options[$key] ?? $empty_value ?? '';
                }

                public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
                {
                    $this->calls++;
                    return array_shift($this->responses);
                }
            };
            $GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_surcharge_limit')] = json_encode(['amount' => 25.0, 'currency' => 'EUR']);
            $GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on')] = time();
            WC_Twoinc::reset_merchant_record_memo();
            $gateway->responses = [['response' => ['code' => 200], 'body' => json_encode([
                'surcharge_limit_amount' => $live_cap,
                'surcharge_limit_currency' => 'EUR',
            ])]];

            $refused = false;
            try {
                $gateway->validate_two_surcharge_grid_field('surcharge_grid', $grid);
            } catch (Exception $e) {
                $refused = true;
                TinyAssert::true(strpos($e->getMessage(), 'EUR ' . $live_cap) !== false, $description . ': the refusal must name the live cap');
            }
            TinyAssert::same($expect_refusal, $refused, $description);
            TinyAssert::same($expected_fetches, $gateway->calls, $description);
        }
    }

    /**
     * The grid's amounts are denominated in the STORE currency, so the note
     * that states the denomination — and the symbol in the limit sentence —
     * must come from the saved woocommerce_currency option, never from the
     * ACTIVE currency of the request. Under a multicurrency plugin an admin
     * browsing in USD was told "Amounts are shown in USD" for numbers the
     * plugin reads as EUR (TWO-25268).
     */
    private static function testSurchargeGridCurrencyNoteNamesTheStoreCurrency(): void
    {
        // Active currency diverges from the store currency, as a
        // multicurrency admin session does.
        $GLOBALS['__twoinc_test_store_currency'] = 'EUR';
        $GLOBALS['__twoinc_test_currency'] = 'USD';
        $gateway = self::validationGateway(['payment_terms_days' => [30]], [30]);
        $html = $gateway->generate_two_surcharge_grid_html('surcharge_grid', []);

        TinyAssert::true(
            strpos($html, 'Amounts are shown in EUR.') !== false,
            'the currency note must name the store currency'
        );
        TinyAssert::true(
            strpos($html, 'Amounts are shown in USD.') === false,
            'the currency note must not name the active currency'
        );
        // Same source for the symbol in the limit sentence. The stub
        // get_woocommerce_currency_symbol() echoes the code back.
        TinyAssert::true(
            strpos($html, 'Enter a limit amount (in EUR )') !== false,
            'the limit sentence symbol must derive from the store currency'
        );

        unset($GLOBALS['__twoinc_test_store_currency']);
        unset($GLOBALS['__twoinc_test_currency']);
        unset($GLOBALS['test_home_url']);
    }

    private static function testSurchargeGridHelpTextOmitsMaxOnCurrencyMismatch(): void
    {
        $limit_option = WC_Twoinc_Brand::prefixed_name('merchant_surcharge_limit');
        $GLOBALS['__twoinc_test_options'][$limit_option] = json_encode(['amount' => 25.0, 'currency' => 'EUR']);

        // Matching store currency: the fixed paragraph claims the enforced
        // maximum, on top of the always-shown base sentence.
        $GLOBALS['__twoinc_test_store_currency'] = 'EUR';
        $gateway = self::validationGateway(['payment_terms_days' => [30]], [30]);
        $html = $gateway->generate_two_surcharge_grid_html('surcharge_grid', []);
        TinyAssert::true(
            strpos($html, 'Enter the amount you want to charge your customer. Max EUR 25.') !== false,
            'expected base + Max sentence for matching currency'
        );
        TinyAssert::true(strpos($html, 'Max 100%.') !== false, 'the percentage ceiling is always claimable');

        // Store currency differs from the cap's: save-validation skips the
        // cap (Woo does no FX conversion), so the fixed help text must not
        // claim a maximum it will not enforce — but the base sentence still
        // renders; "no cap" must not mean "no help at all" (TWO-25498).
        $GLOBALS['__twoinc_test_store_currency'] = 'NOK';
        $html = $gateway->generate_two_surcharge_grid_html('surcharge_grid', []);
        TinyAssert::true(strpos($html, 'Max EUR') === false, 'fixed Max sentence must be omitted on currency mismatch');
        TinyAssert::true(strpos($html, 'Max NOK') === false, 'no fixed maximum may be claimed on currency mismatch');
        TinyAssert::true(
            strpos($html, 'twoinc-surcharge-grid-help--fixed"') !== false,
            'the fixed help paragraph always renders, cap or not'
        );
        TinyAssert::true(strpos($html, 'Max 100%.') !== false, 'percentage ceiling is always claimable');
        unset($GLOBALS['__twoinc_test_store_currency']);

        // An active-currency-only divergence is NOT a mismatch: the cap is
        // enforced against store-denominated amounts, so the Max sentence
        // must still be claimed (TWO-25268).
        $GLOBALS['__twoinc_test_currency'] = 'NOK';
        $html = $gateway->generate_two_surcharge_grid_html('surcharge_grid', []);
        TinyAssert::true(
            strpos($html, 'Max EUR 25.') !== false,
            'the Max sentence must survive an active-currency-only divergence'
        );
        unset($GLOBALS['__twoinc_test_currency']);
        unset($GLOBALS['test_home_url']);
    }

    /**
     * The grid table and the notes/help paragraphs below it must sit inside
     * ONE width container (.twoinc-surcharge-grid-container, max-width in
     * admin.css) so the help text wraps at the grid's width rather than the
     * full width of the WooCommerce settings cell. The table therefore
     * carries no width of its own — admin.css makes it 100% of the
     * container.
     */
    private static function testSurchargeGridNotesShareTheGridsWidthContainer(): void
    {
        $gateway = self::validationGateway(['payment_terms_days' => [30]], [30]);
        $html = $gateway->generate_two_surcharge_grid_html('surcharge_grid', []);

        $open = strpos($html, '<div class="twoinc-surcharge-grid-container">');
        TinyAssert::true($open !== false, 'expected a single width container around the grid');
        $close = strrpos($html, '</div>');
        TinyAssert::true($close !== false && $close > $open, 'container must be closed after its contents');

        // Grid and every note/help paragraph live inside that container.
        foreach (['<table class="widefat twoinc-surcharge-grid"', 'twoinc-surcharge-grid-currency-note', 'twoinc-surcharge-grid-help--percentage', 'twoinc-surcharge-grid-empty'] as $needle) {
            $at = strpos($html, $needle);
            TinyAssert::true($at !== false && $at > $open && $at < $close, $needle . ' must render inside the width container');
        }

        // No competing width on the table itself — the container owns it.
        TinyAssert::true(strpos($html, 'max-width:620px') === false, 'the table must not carry its own width');
    }

    // ── Surcharge tax treatment (TWO-25070) ────────────────────────────

    /**
     * Gateway fake for the surcharge cart-fee path: options injected, one
     * merchant term offered, and the pricing endpoint canned to quote a
     * 12.50 buyer fee share.
     */
    private static function surchargeFeeGateway(array $options): WC_Twoinc
    {
        return new class ($options) extends WC_Twoinc {
            private $options;

            public function __construct($options = [])
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
                $this->options = $options;
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function get_merchant_available_terms(): array
            {
                return $this->options['__test_available_terms'] ?? [14, 30, 60, 90];
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                if (strpos($endpoint, '/v1/pricing/order/fee') === 0) {
                    return [
                        'response' => ['code' => 200],
                        'body' => json_encode(['buyer_fee_share' => '12.50', 'currency' => 'EUR']),
                    ];
                }
                return new WP_Error();
            }
        };
    }

    /**
     * Drive the woocommerce_cart_calculate_fees handler end-to-end (session
     * gateway match, term resolution, fee quote, add_fee) against a
     * StubFeeCart, and return the cart for assertions on the recorded
     * add_fee call. $options rides on top of a minimal enabled-surcharge
     * configuration.
     */
    private static function runApplyCartFee(array $options, ?StubFeeCart $cart = null): StubFeeCart
    {
        $gateway = self::surchargeFeeGateway(array_merge([
            'surcharge_type' => 'percentage',
            'payment_terms_days' => [30],
            'surcharge_grid' => [30 => ['percentage' => 2.0]],
        ], $options));
        return self::withGatewayInstance($gateway, static function () use ($gateway, $cart) {
            WC_Twoinc_Payment_Terms::reset_fee_cache();
            WC()->session = new StubSession();
            WC()->session->set('chosen_payment_method', $gateway->id);
            WC()->customer = new StubCustomer('US');
            $cart = $cart ?? new StubFeeCart();
            $before = count($cart->fees);
            WC_Twoinc_Payment_Terms::apply_cart_fee($cart);
            TinyAssert::same($before + 1, count($cart->fees), 'expected exactly one surcharge fee line');
            return $cart;
        });
    }

    private static function testSurchargeFeeStandardModeUnchanged(): void
    {
        // Regression pin: no tax-treatment option stored (pre-feature
        // install) → the pre-feature 3-arg taxable call, byte-for-byte, so
        // WC taxes the fee under Standard exactly as today.
        $GLOBALS['__twoinc_test_tax_classes'] = ['Reduced rate'];
        $GLOBALS['__twoinc_test_tax_rates'] = ['' => [25.0], 'reduced-rate' => [5.0]];

        $fee = self::runApplyCartFee([])->fees[0];
        TinyAssert::same(3, $fee['argc'], 'standard mode must keep the pre-feature 3-arg add_fee call');
        TinyAssert::same(true, $fee['taxable']);
        TinyAssert::same(12.5, $fee['amount']);
        TinyAssert::same(12.5 * 0.25, $fee['tax'], 'standard mode taxes at the Standard rate');

        // An explicit 'standard' selection is identical.
        $fee = self::runApplyCartFee(['surcharge_tax_treatment' => 'standard'])->fees[0];
        TinyAssert::same(3, $fee['argc']);
        TinyAssert::same(true, $fee['taxable']);
    }

    private static function testSurchargeFeeCustomClassTaxedAtSelectedClassRates(): void
    {
        // 'B2B Levy' carries TWO simultaneous destination-matched rate rows
        // (the US state+local / CA GST+PST shape): WC's engine applies them
        // additively, and the fee must be taxed at 5% + 2%, not at the 25%
        // Standard rate.
        $GLOBALS['__twoinc_test_tax_classes'] = ['B2B Levy', 'Reduced rate'];
        $GLOBALS['__twoinc_test_tax_rates'] = [
            '' => [25.0],
            'b2b-levy' => [5.0, 2.0],
            'reduced-rate' => [10.0],
        ];

        $fee = self::runApplyCartFee([
            'surcharge_tax_treatment' => 'custom_class',
            'surcharge_tax_class' => 'b2b-levy',
        ])->fees[0];
        TinyAssert::same(4, $fee['argc'], 'custom_class mode must pass the tax_class argument');
        TinyAssert::same(true, $fee['taxable']);
        TinyAssert::same('b2b-levy', $fee['tax_class']);
        // 5% + 2% of 12.50 = 0.875 (exact in binary floating point).
        TinyAssert::same(0.875, $fee['tax'], 'multi-rate rows for the selected class stack additively');
    }

    private static function testSurchargeFeeAlwaysZeroNeverTaxed(): void
    {
        // Fat Standard rate and a "Zero rate" class that a merchant has
        // (mis)filled with rate rows: always_zero must not consult either —
        // it is add_fee(…, taxable: false), not a binding to any class, so
        // the guarantee is destination-independent by construction.
        $GLOBALS['__twoinc_test_tax_classes'] = ['Zero rate'];
        $GLOBALS['__twoinc_test_tax_rates'] = ['' => [25.0], 'zero-rate' => [19.0]];

        $fee = self::runApplyCartFee(['surcharge_tax_treatment' => 'always_zero'])->fees[0];
        TinyAssert::same(3, $fee['argc'], 'always_zero must not pass a tax class');
        TinyAssert::same(false, $fee['taxable']);
        TinyAssert::same(0.0, $fee['tax']);
    }

    /**
     * Drive the wc-ajax term-fees handler and return the chip payload for
     * the single offered term. Same options shape as runApplyCartFee(), so
     * one option set can be sent down both the chip and the line-item path.
     */
    private static function runAjaxTermFees(array $options): array
    {
        $gateway = self::surchargeFeeGateway(array_merge([
            'surcharge_type' => 'percentage',
            'payment_terms_days' => [30],
            'surcharge_grid' => [30 => ['percentage' => 2.0]],
        ], $options));
        return self::withGatewayInstance($gateway, static function () {
            WC_Twoinc_Payment_Terms::reset_fee_cache();
            WC()->session = new StubSession();
            WC()->customer = new StubCustomer('US');
            WC()->cart = new StubFeeCart();
            unset($GLOBALS['__twoinc_test_ajax_json']);
            WC_Twoinc_Payment_Terms::ajax_term_fees();
            $json = $GLOBALS['__twoinc_test_ajax_json'] ?? [];
            TinyAssert::same(true, $json['success'] ?? null, 'the term-fees handler must succeed');
            return $json['data']['fees'][30];
        });
    }

    private static function testSurchargeChipAmountMatchesFeeLineTaxBasis(): void
    {
        // The chip and the fee line must show the same money. The
        // quote is net; WC grosses the LINE up when the shop displays prices
        // including tax, so the chip has to gross up identically — under the
        // same tax treatment, never the pricing API's own rate.
        $GLOBALS['__twoinc_test_tax_classes'] = ['B2B Levy', 'Zero rate'];
        $GLOBALS['__twoinc_test_tax_rates'] = ['' => [20.0], 'b2b-levy' => [5.0, 3.0], 'zero-rate' => [19.0]];

        foreach (
            [
                [false, [], '€12.50', 'excluding tax: the chip stays at the net quote'],
                [true, [], '€15.00', 'including tax, standard treatment: + the Standard rate'],
                [true, ['surcharge_tax_treatment' => 'standard'], '€15.00', 'including tax, explicit standard'],
                [
                    true,
                    ['surcharge_tax_treatment' => 'custom_class', 'surcharge_tax_class' => 'b2b-levy'],
                    '€13.50',
                    'including tax, custom class: the class rate rows, stacked, not Standard',
                ],
                [
                    true,
                    ['surcharge_tax_treatment' => 'custom_class', 'surcharge_tax_class' => 'deleted-class'],
                    '€15.00',
                    'including tax, dead class: degraded to Standard, same as the line',
                ],
                [
                    true,
                    ['surcharge_tax_treatment' => 'always_zero'],
                    '€12.50',
                    'including tax, always_zero: untaxed by construction, so still net',
                ],
            ] as $case
        ) {
            list($display_incl_tax, $options, $expected, $description) = $case;
            $GLOBALS['__twoinc_test_display_incl_tax'] = $display_incl_tax;

            TinyAssert::same($expected, self::runAjaxTermFees($options)['buyer_fee_share_display'], $description);

            // The chip against what the fee LINE will actually show.
            $fee = self::runApplyCartFee($options)->fees[0];
            $line = WC_Twoinc_Payment_Terms::format_fee_amount(
                $display_incl_tax ? $fee['amount'] + $fee['tax'] : $fee['amount'],
                'EUR'
            );
            TinyAssert::same($line, $expected, 'chip and fee line disagree — ' . $description);
        }
    }

    /**
     * The default fee-line wording spells the term the way the chip does, so
     * an end-of-month order's summary cannot understate when it falls due.
     */
    private static function testSurchargeFeeLabelDefaultWordingPerTermsBasis(): void
    {
        foreach (
            [
                ['standard', 14, 'Payment terms fee - 14 days', 'standard 14-day term'],
                ['standard', 30, 'Payment terms fee - 30 days', 'standard 30-day term'],
                ['standard', 90, 'Payment terms fee - 90 days', 'standard 90-day term'],
                ['end_of_month', 30, 'Payment terms fee - 30 days from end of month', 'EOM 30-day term'],
                ['end_of_month', 45, 'Payment terms fee - 45 days from end of month', 'EOM 45-day term'],
                ['end_of_month', 60, 'Payment terms fee - 60 days from end of month', 'EOM 60-day term'],
            ] as $case
        ) {
            list($type, $days, $expected, $description) = $case;
            $fee = self::runApplyCartFee([
                'payment_terms_type' => $type,
                'payment_terms_days' => [],
                'payment_terms_custom_days' => $days,
                '__test_available_terms' => [$days],
                'surcharge_grid' => [$days => ['percentage' => 2.0]],
            ])->fees[0];
            TinyAssert::same($expected, $fee['name'], 'default label, ' . $description);
        }
    }

    /**
     * A merchant template and a brand overlay label are both verbatim: the
     * end-of-month suffix belongs to the default wording alone.
     */
    private static function testSurchargeFeeLabelOverridesIgnoreTermsBasis(): void
    {
        foreach (
            [
                ['standard', null, 'Custom fee - 30 days', 'merchant template, standard terms'],
                ['end_of_month', null, 'Custom fee - 30 days', 'merchant template, EOM terms'],
                ['standard', 'feelabelbrand', 'Overlay fee line', 'brand label, standard terms'],
                ['end_of_month', 'feelabelbrand', 'Overlay fee line', 'brand label, EOM terms'],
            ] as $case
        ) {
            list($type, $brand, $expected, $description) = $case;
            $options = ['payment_terms_type' => $type];
            if ($brand === null) {
                $options['surcharge_line_description'] = 'Custom fee - %s days';
            } else {
                WC_Twoinc_Brand::reset();
                remove_all_filters('twoinc_brand_file');
                add_filter('twoinc_brand_file', static function ($file) use ($brand) {
                    return __DIR__ . '/fixtures/' . $brand . '.php';
                });
            }

            $fee = self::runApplyCartFee($options)->fees[0];
            TinyAssert::same($expected, $fee['name'], 'override label, ' . $description);

            if ($brand !== null) {
                remove_all_filters('twoinc_brand_file');
                WC_Twoinc_Brand::reset();
            }
        }
    }

    private static function testSurchargeFeeCustomClassFallsBackWhenClassDeleted(): void
    {
        // The stored class was deleted from WooCommerce → Settings → Tax.
        // Core's add_fee would silently tax it as Standard; the resolver
        // must degrade to EXPLICIT standard treatment instead (same tax
        // outcome, but visible in settings and never passing a dead slug).
        $GLOBALS['__twoinc_test_tax_classes'] = ['Reduced rate'];
        $GLOBALS['__twoinc_test_tax_rates'] = ['' => [25.0], 'reduced-rate' => [5.0]];

        $options = [
            'surcharge_tax_treatment' => 'custom_class',
            'surcharge_tax_class' => 'deleted-class',
        ];
        $settings = WC_Twoinc_Payment_Terms::get_surcharge_settings(
            self::surchargeFeeGateway(array_merge(['surcharge_type' => 'percentage'], $options))
        );
        TinyAssert::same('standard', $settings['tax_treatment'], 'a dead slug must degrade to standard treatment');
        TinyAssert::same('', $settings['tax_class']);

        $fee = self::runApplyCartFee($options)->fees[0];
        TinyAssert::same(3, $fee['argc'], 'fallback must use the plain 3-arg call, never a dead slug');
        TinyAssert::same(true, $fee['taxable']);
        TinyAssert::same(12.5 * 0.25, $fee['tax'], 'fallback taxes at the Standard rate');

        // An empty stored class in custom_class mode degrades the same way.
        $settings = WC_Twoinc_Payment_Terms::get_surcharge_settings(
            self::surchargeFeeGateway(['surcharge_type' => 'percentage', 'surcharge_tax_treatment' => 'custom_class'])
        );
        TinyAssert::same('standard', $settings['tax_treatment']);
    }

    private static function testSurchargeTaxSettingsValidationAndStaleNotice(): void
    {
        $GLOBALS['__twoinc_test_tax_classes'] = ['B2B Levy'];

        // Options are built live from WC_Tax, keyed by slug.
        $gateway = self::surchargeFeeGateway([]);
        $options = $gateway->get_surcharge_tax_class_options();
        TinyAssert::same(['', 'b2b-levy'], array_keys($options));
        TinyAssert::same('B2B Levy', $options['b2b-levy']);

        // A pathological class name whose slug sanitises to '' is skipped —
        // it must not overwrite the '' placeholder option.
        $GLOBALS['__twoinc_test_tax_classes'] = ['!!!', 'B2B Levy'];
        $options = $gateway->get_surcharge_tax_class_options();
        TinyAssert::same(['', 'b2b-levy'], array_keys($options), 'empty-slug class must not clobber the placeholder');
        TinyAssert::same('— select a tax class —', $options['']);
        $GLOBALS['__twoinc_test_tax_classes'] = ['B2B Levy'];

        // Save-validation: live slug and '' pass, a dead slug is rejected
        // (WC's select validation does not enforce option membership).
        TinyAssert::same('b2b-levy', $gateway->validate_surcharge_tax_class_field('surcharge_tax_class', 'b2b-levy'));
        TinyAssert::same('', $gateway->validate_surcharge_tax_class_field('surcharge_tax_class', ''));
        $threw = false;
        try {
            $gateway->validate_surcharge_tax_class_field('surcharge_tax_class', 'deleted-class');
        } catch (Exception $e) {
            $threw = true;
        }
        TinyAssert::true($threw, 'a non-live tax class must be rejected at save');

        // Treatment validation enforces the OFFERED modes. 'always_zero' is
        // no longer offered to a shop that does not already store it, so it is
        // rejected here too — the rule is not UI-only (TWO-25279).
        TinyAssert::same('standard', $gateway->validate_surcharge_tax_treatment_field('surcharge_tax_treatment', 'standard'));
        $threw = false;
        try {
            $gateway->validate_surcharge_tax_treatment_field('surcharge_tax_treatment', 'always_zero');
        } catch (Exception $e) {
            $threw = true;
        }
        TinyAssert::true($threw, 'a shop that never stored the never-taxed mode cannot newly post it');
        $threw = false;
        try {
            $gateway->validate_surcharge_tax_treatment_field('surcharge_tax_treatment', 'zero_rate_class');
        } catch (Exception $e) {
            $threw = true;
        }
        TinyAssert::true($threw);

        // Stale-selection notice: shown only when custom_class is selected
        // AND the stored slug no longer matches a live class.
        $stale = self::surchargeFeeGateway([
            'surcharge_tax_treatment' => 'custom_class',
            'surcharge_tax_class' => 'deleted-class',
        ]);
        TinyAssert::true(strpos($stale->get_surcharge_tax_class_stale_notice(), 'no longer exists') !== false);

        // The stored slug is echoed into the settings description (raw HTML
        // context) — a crafted value must come out HTML-escaped.
        $crafted = self::surchargeFeeGateway([
            'surcharge_tax_treatment' => 'custom_class',
            'surcharge_tax_class' => '<script>alert(1)</script>',
        ]);
        $notice = $crafted->get_surcharge_tax_class_stale_notice();
        TinyAssert::true(strpos($notice, '<script>') === false, 'stale notice must HTML-escape the stored slug');
        TinyAssert::true(strpos($notice, '&lt;script&gt;') !== false);

        $healthy = self::surchargeFeeGateway([
            'surcharge_tax_treatment' => 'custom_class',
            'surcharge_tax_class' => 'b2b-levy',
        ]);
        TinyAssert::same('', $healthy->get_surcharge_tax_class_stale_notice());
        $standard = self::surchargeFeeGateway([
            'surcharge_tax_treatment' => 'standard',
            'surcharge_tax_class' => 'deleted-class',
        ]);
        TinyAssert::same('', $standard->get_surcharge_tax_class_stale_notice(), 'no notice outside custom_class mode');
    }

    /**
     * TWO-25279: the never-taxed treatment is a plugin-supplied mode, not a
     * tax rule the merchant set up, so it is never offered — an untaxed fee is
     * a 0%-rate tax class under "Specific tax class".
     *
     * Enforce-only, with NO grandfathering: a shop that already stores the
     * mode does not get the option back, is refused at save, and is told so
     * loudly on the settings page. Its stored value is never silently
     * rewritten, so the fee stays untaxed at checkout until the merchant
     * chooses — which is exactly why the notice has to be visible.
     */
    private static function testNeverTaxedTreatmentSuppressedUnconditionally(): void
    {
        $GLOBALS['__twoinc_test_tax_classes'] = ['B2B Levy'];

        // Never configured -> not offered. No raw settings row at all, which
        // is the fresh-install shape.
        unset($GLOBALS['__twoinc_test_options']);
        $fresh = self::surchargeFeeGateway([]);
        TinyAssert::same(
            ['', 'standard', 'custom_class'],
            array_keys($fresh->get_surcharge_tax_treatment_options()),
            'a shop that never chose is not offered the never-taxed mode'
        );
        TinyAssert::same('', $fresh->get_surcharge_never_taxed_notice(), 'nothing to report on a fresh install');

        // On another mode -> still not offered, still nothing to report.
        $standard = self::surchargeFeeGateway(['surcharge_tax_treatment' => 'standard']);
        $GLOBALS['__twoinc_test_options'][$standard->get_option_key()] = [
            'surcharge_tax_treatment' => 'standard',
        ];
        TinyAssert::same(
            ['', 'standard', 'custom_class'],
            array_keys($standard->get_surcharge_tax_treatment_options()),
            'a shop on another mode is not offered the never-taxed mode'
        );
        TinyAssert::same('', $standard->get_surcharge_never_taxed_notice(), 'a real treatment is not reported');

        // Already stored -> STILL not offered (no grandfathering), and the
        // settings field renders the same suppressed list.
        //
        // Driven off the RAW settings row, which is what the production code
        // reads: $this->settings is still empty while init_form_fields() runs,
        // so a test that only injected the harness option array would pass
        // with the source reverted.
        $legacy = self::surchargeFeeGateway([
            'surcharge_type' => 'percentage',
            'surcharge_tax_treatment' => WC_Twoinc::NEVER_TAXED_SURCHARGE_TREATMENT,
        ]);
        $GLOBALS['__twoinc_test_options'][$legacy->get_option_key()] = [
            'surcharge_type' => 'percentage',
            'surcharge_tax_treatment' => WC_Twoinc::NEVER_TAXED_SURCHARGE_TREATMENT,
        ];
        TinyAssert::same(
            ['', 'standard', 'custom_class'],
            array_keys($legacy->get_surcharge_tax_treatment_options()),
            'a shop already storing the mode does NOT get the option back'
        );
        $legacy->init_form_fields();
        TinyAssert::same(
            ['', 'standard', 'custom_class'],
            array_keys($legacy->form_fields['surcharge_tax_treatment']['options']),
            'the settings field must render the suppressed list, not a hardcoded one'
        );

        // Fail loud: the field carries a VISIBLE error (not a tooltip), and it
        // names the consequence rather than merely saying "invalid".
        $notice = $legacy->get_surcharge_never_taxed_notice();
        TinyAssert::true($notice !== '', 'a shop storing the mode must be told');
        TinyAssert::true(strpos($notice, 'UNTAXED') !== false, 'the notice spells out the consequence');
        TinyAssert::same(
            $notice,
            $legacy->form_fields['surcharge_tax_treatment']['description'],
            'the notice must be the visible field description, not the tooltip'
        );
        TinyAssert::true(
            is_string($legacy->form_fields['surcharge_tax_treatment']['desc_tip'])
            && strpos($legacy->form_fields['surcharge_tax_treatment']['desc_tip'], 'Standard applies') !== false,
            'the help text moves to the tooltip so the error can occupy the visible slot'
        );

        // The notice must read the RAW settings row, not $this->get_option():
        // it is called from init_form_fields(), which the constructor runs
        // BEFORE init_settings(), so $this->settings is still empty and
        // get_option() would silently report no stored treatment — dropping
        // the one warning this exists to raise. A gateway whose injected
        // option layer is empty but whose raw row holds the mode must still be
        // warned, which a test that only injected the option layer could not
        // tell apart.
        $rawOnly = self::surchargeFeeGateway([]);
        $GLOBALS['__twoinc_test_options'][$rawOnly->get_option_key()] = [
            'surcharge_tax_treatment' => WC_Twoinc::NEVER_TAXED_SURCHARGE_TREATMENT,
        ];
        TinyAssert::same('', $rawOnly->get_option('surcharge_tax_treatment'), 'pin: the injected option layer is empty for this gateway');
        TinyAssert::true(
            $rawOnly->get_surcharge_never_taxed_notice() !== '',
            'the notice must read the raw settings row, not $this->settings'
        );

        // Refused at save, on BOTH fields, with no already-stored exemption.
        $threw = false;
        $message = '';
        try {
            $legacy->validate_surcharge_tax_treatment_field(
                'surcharge_tax_treatment',
                WC_Twoinc::NEVER_TAXED_SURCHARGE_TREATMENT
            );
        } catch (Exception $e) {
            $threw = true;
            $message = $e->getMessage();
        }
        TinyAssert::true($threw, 'resubmitting the stored mode is refused — there is no grandfathering');
        TinyAssert::true(
            strpos($message, 'untaxed for every destination') !== false,
            'the refusal names the consequence, not just "one of the offered modes"'
        );
        $threw = false;
        try {
            $legacy->validate_surcharge_type_field('surcharge_type', 'percentage');
        } catch (Exception $e) {
            $threw = true;
        }
        TinyAssert::true($threw, 'the surcharge-type gate refuses to keep surcharges enabled against it');

        // The merchant tax configuration is NOT rewritten by any of the above
        // — the fee really is still untaxed at checkout, which is what the
        // notice exists to surface.
        TinyAssert::same(
            WC_Twoinc::NEVER_TAXED_SURCHARGE_TREATMENT,
            $GLOBALS['__twoinc_test_options'][$legacy->get_option_key()]['surcharge_tax_treatment'],
            'reading and reporting must not silently rewrite the stored treatment'
        );
        TinyAssert::same(
            WC_Twoinc::NEVER_TAXED_SURCHARGE_TREATMENT,
            WC_Twoinc_Payment_Terms::resolve_surcharge_tax_treatment($legacy)['treatment'],
            'the runtime still applies the stored treatment — no silent migration'
        );

        // The shared predicate: exact match only. A padded row resolves to
        // Standard at checkout, so it must NOT be reported as never-taxed —
        // it is refused as unoffered instead.
        TinyAssert::true($fresh->is_never_taxed_surcharge_treatment('always_zero'));
        foreach (['', ' always_zero ', 'always_zero ', 'standard', 'custom_class', null, false, 0, []] as $other) {
            TinyAssert::same(
                false,
                $fresh->is_never_taxed_surcharge_treatment($other),
                'must NOT read as never-taxed: ' . var_export($other, true)
            );
        }
        $padded = self::surchargeFeeGateway([
            'surcharge_type' => 'percentage',
            'surcharge_tax_treatment' => ' always_zero ',
        ]);
        $GLOBALS['__twoinc_test_options'][$padded->get_option_key()] = [
            'surcharge_type' => 'percentage',
            'surcharge_tax_treatment' => ' always_zero ',
        ];
        TinyAssert::same(
            '',
            $padded->get_surcharge_never_taxed_notice(),
            'a padded row resolves to Standard at checkout, so claiming it is untaxed would be false'
        );
        TinyAssert::same(
            'standard',
            WC_Twoinc_Payment_Terms::resolve_surcharge_tax_treatment($padded)['treatment'],
            'pin the resolver behaviour the notice is calibrated against'
        );
        unset($GLOBALS['__twoinc_test_options']);

        $blanked = self::surchargeFeeGateway(['surcharge_type' => 'percentage', 'surcharge_tax_treatment' => '']);
        $threw = false;
        try {
            $blanked->validate_surcharge_type_field('surcharge_type', 'percentage');
        } catch (Exception $e) {
            $threw = true;
        }
        TinyAssert::true($threw, 'the surcharge-type gate also rejects a blanked treatment');
    }

    private static function testSurchargeTaxTreatmentRequiresExplicitSelection(): void
    {
        $GLOBALS['__twoinc_test_tax_classes'] = ['B2B Levy'];

        // Field definition: placeholder option first, NO pre-selected
        // default — a never-configured shop starts unselected.
        $gateway = self::surchargeFeeGateway([]);
        $gateway->init_form_fields();
        $field = $gateway->form_fields['surcharge_tax_treatment'];
        TinyAssert::same('', $field['default'], 'treatment must not default to any mode');
        TinyAssert::true(
            strpos($field['desc_tip'], 'Never taxed') === false,
            'the help text must not offer the never-taxed mode as a choice'
        );
        TinyAssert::same('', $field['description'], 'the visible slot is empty until there is an error to report');
        TinyAssert::same(['', 'standard', 'custom_class'], array_keys($field['options']));
        TinyAssert::same('-- Select surcharge tax treatment --', $field['options']['']);

        // The '' placeholder is storable while surcharges stay disabled.
        $off = self::surchargeFeeGateway(['surcharge_type' => 'none']);
        TinyAssert::same('', $off->validate_surcharge_tax_treatment_field('surcharge_tax_treatment', ''));

        // ...but rejected when the SAME save enables surcharges (the
        // posted sibling value wins over the stored one).
        $off->test_post_data = [$off->get_field_key('surcharge_type') => 'percentage'];
        $threw = false;
        try {
            $off->validate_surcharge_tax_treatment_field('surcharge_tax_treatment', '');
        } catch (Exception $e) {
            $threw = true;
        }
        TinyAssert::true($threw, 'empty treatment must be rejected while enabling surcharges');

        // ...and when surcharges are already enabled in stored settings —
        // no silent save-as-standard.
        $on = self::surchargeFeeGateway(['surcharge_type' => 'fixed']);
        $threw = false;
        try {
            $on->validate_surcharge_tax_treatment_field('surcharge_tax_treatment', '');
        } catch (Exception $e) {
            $threw = true;
        }
        TinyAssert::true($threw, 'empty treatment must be rejected while surcharges are enabled');

        // ENABLING surcharges is itself blocked while no treatment is
        // selected: WooCommerce's per-field validation only skips the
        // failing field, so without this a save could still flip the type
        // on while the treatment error merely left the treatment unset.
        $fresh = self::surchargeFeeGateway([]);
        $threw = false;
        try {
            $fresh->validate_surcharge_type_field('surcharge_type', 'percentage');
        } catch (Exception $e) {
            $threw = true;
        }
        TinyAssert::true($threw, 'enabling surcharges with no treatment must be blocked');

        // Enabling and picking a treatment in the same save passes.
        $fresh->test_post_data = [$fresh->get_field_key('surcharge_tax_treatment') => 'standard'];
        TinyAssert::same('percentage', $fresh->validate_surcharge_type_field('surcharge_type', 'percentage'));

        // ...but not with a mode the shop is not offered. Both validators must
        // agree, or the type gate passes, the treatment field throws, WC keeps
        // the old (blank) treatment, and the shop ends up with surcharges
        // enabled and no treatment — the very state this gate exists to
        // prevent (TWO-25279).
        $fresh->test_post_data = [$fresh->get_field_key('surcharge_tax_treatment') => 'always_zero'];
        $threw = false;
        try {
            $fresh->validate_surcharge_type_field('surcharge_type', 'percentage');
        } catch (Exception $e) {
            $threw = true;
        }
        TinyAssert::true($threw, 'the type gate must refuse a treatment the shop is not offered');

        // Disabling never needs a treatment.
        TinyAssert::same('none', self::surchargeFeeGateway([])->validate_surcharge_type_field('surcharge_type', 'none'));

        // Persisted-value nuance: a merchant whose STORED treatment is
        // 'standard' (accepted under the old default) is untouched — the
        // value round-trips through save-validation and the runtime
        // resolver reads it as-is.
        $legacy = self::surchargeFeeGateway(['surcharge_type' => 'percentage', 'surcharge_tax_treatment' => 'standard']);
        TinyAssert::same('standard', $legacy->validate_surcharge_tax_treatment_field('surcharge_tax_treatment', 'standard'));
        TinyAssert::same('percentage', $legacy->validate_surcharge_type_field('surcharge_type', 'percentage'));
        TinyAssert::same('standard', WC_Twoinc_Payment_Terms::resolve_surcharge_tax_treatment($legacy)['treatment']);

        // A shop that enabled surcharges BEFORE the treatment field existed
        // (enabled type, no stored treatment) keeps the pre-feature runtime
        // behaviour: the resolver degrades '' to 'standard' — checkout is
        // never blocked by the new admin rule.
        $prefeature = self::surchargeFeeGateway(['surcharge_type' => 'percentage']);
        TinyAssert::same('standard', WC_Twoinc_Payment_Terms::resolve_surcharge_tax_treatment($prefeature)['treatment']);
    }

    private static function testPaymentTermsValidationRequiresSelection(): void
    {
        $gateway = self::gateway();
        $custom_key = $gateway->get_field_key('payment_terms_custom_days');

        // Valid selection normalises to sorted unique ints within brand terms
        unset($_POST[$custom_key]);
        TinyAssert::same([30, 60], $gateway->validate_two_payment_terms_field('payment_terms_days', ['60', '30', '7']));

        // Empty selection + no custom term → rejected (selection mandatory)
        $threw = false;
        try {
            $gateway->validate_two_payment_terms_field('payment_terms_days', []);
        } catch (Exception $e) {
            $threw = true;
        }
        TinyAssert::true($threw);

        // Empty selection, and a custom term checkout would offer satisfies it. The merchant
        // record here offers [14, 30, 60, 90].
        $cases = [
            ['60', true, 'a custom term the record offers stands in for a selection'],
            ['45', false, 'a custom term checkout would not offer does not'],
            ['30.0', false, 'a custom term that is not a number of days does not'],
        ];
        foreach ($cases as [$custom, $accepted, $description]) {
            $_POST[$custom_key] = $custom;
            $threw = false;
            try {
                $gateway->validate_two_payment_terms_field('payment_terms_days', []);
            } catch (Exception $e) {
                $threw = true;
            }
            TinyAssert::same($accepted, !$threw, $description);
        }
        unset($_POST[$custom_key]);
    }

    /**
     * The one normalisation of a stored custom term: every consumer reads through it, so
     * a hand-edited row cannot be blank to one reading and a term to another.
     */
    private static function testStoredCustomTermNormalisation(): void
    {
        $cases = [
            ['', true, null, false, 'an unset value is blank'],
            ['   ', true, null, false, 'whitespace only is blank'],
            ['0', true, null, false, 'a zero is not a term and reads as blank'],
            ['000', true, null, false, 'any run of zeros reads as blank'],
            [null, true, null, false, 'a missing row is blank'],
            [[], true, null, false, 'a non-scalar row is blank'],
            ['30', false, 30, false, 'a plain day count is that term'],
            ['007', false, 7, false, 'leading zeros normalise to the same term'],
            ['  30  ', false, 30, false, 'surrounding whitespace is trimmed'],
            ['30.0', false, null, true, 'a decimal is stored but unusable'],
            ['1e2', false, null, true, 'exponent notation is stored but unusable'],
            ['-5', false, null, true, 'a negative is stored but unusable'],
            ['abc', false, null, true, 'text is stored but unusable'],
        ];
        foreach ($cases as [$value, $blank, $days, $unusable, $description]) {
            TinyAssert::same($blank, WC_Twoinc_Stored_Term::is_blank($value), $description . ' — is_blank');
            TinyAssert::same($days, WC_Twoinc_Stored_Term::days($value), $description . ' — days');
            TinyAssert::same($unusable, WC_Twoinc_Stored_Term::is_unusable($value), $description . ' — is_unusable');
        }
    }

    /**
     * The deprecated field renders as keep-or-remove: the only edit offered is the only
     * one the save accepts — and is hidden where nothing is stored or where the value folds into
     * an offered term's checkbox. Hidden, not dropped: the row still posts, which is what lets
     * that fold-in happen.
     */
    private static function testDeprecatedCustomTermRendersKeepOrRemove(): void
    {
        // self::gateway() offers [14, 30, 60, 90] from the merchant record.
        $cases = [
            ['', true, '', 'nothing stored — hidden, remove is the only option'],
            ['0', true, '<option value="0" selected="selected">0</option>', 'a zero reads as blank — hidden'],
            ['45', false, '<option value="45" selected="selected">45 days</option>', 'a term no standard checkbox offers — shown, keep or remove'],
            ['30', true, '<option value="30" selected="selected">30 days</option>', 'a term offered as standard — hidden, the save folds it in'],
            ['abc', false, '<option value="abc" selected="selected">abc</option>', 'an unusable value — shown verbatim so it can be corrected'],
            [
                '<b>x',
                false,
                '<option value="&lt;b&gt;x" selected="selected">&lt;b&gt;x</option>',
                'a value carrying markup — escaped in the option and in the help text',
            ],
        ];
        $gateway = self::gateway();
        $option_key = $gateway->get_option_key();
        foreach ($cases as [$stored, $hidden, $keep_option, $description]) {
            $GLOBALS['__twoinc_test_options'][$option_key] = [
                'payment_terms_days' => ['14'],
                'payment_terms_custom_days' => $stored,
            ];
            $gateway->init_settings();
            $html = $gateway->generate_two_custom_payment_days_html('payment_terms_custom_days', []);

            TinyAssert::same($hidden, strpos($html, 'style="display:none;"') !== false, $description . ' — row visibility');
            TinyAssert::true(strpos($html, '<select ') !== false, $description . ' — the control is a select');
            TinyAssert::true(strpos($html, '<input') === false, $description . ' — never a text input');
            TinyAssert::true(
                strpos($html, 'disabled') === false,
                $description . ' — a row that does not post reads as a removal'
            );
            TinyAssert::true(
                strpos($html, '<option value="">Remove</option>') !== false,
                $description . ' — remove is always offered'
            );
            TinyAssert::same(
                $keep_option === '' ? 1 : 2,
                substr_count($html, '<option '),
                $description . ' — exactly the keep and remove options'
            );
            if ($keep_option !== '') {
                TinyAssert::true(strpos($html, $keep_option) !== false, $description . ' — the keep option carries the stored value');
            }
            TinyAssert::true(
                strpos($html, 'Legacy setting.') !== false,
                $description . ' — the help text says the setting is legacy'
            );
            TinyAssert::true(
                strpos($html, '<b>') === false,
                $description . ' — the stored value never renders as markup'
            );
        }
    }

    /**
     * Drives the real save loop. The stored value may be removed but never replaced;
     * something that is not a number of days blocks the whole section save while it stands; and a
     * value the merchant record offers as a standard term is folded onto that term's checkbox
     * and announced, never cleared silently.
     */
    private static function testDeprecatedCustomTermSaveStates(): void
    {
        // [stored custom, posted custom, saved custom, saved ticked days, error, notice, description]
        $cases = [
            ['', '', '', [14], '', '', 'nothing stored and nothing posted saves cleanly'],
            ['0', '0', '0', [14], '', '', 'a zero is left where it lies'],
            ['45', '45', '45', [14], '', '', 'a term no standard checkbox offers is kept as it is'],
            ['45', '', '', [14], '', '', 'removal is accepted'],
            ['45', null, '45', [14], '', '', 'a post carrying no row leaves the stored term alone'],
            [
                '45',
                [],
                '45',
                [14],
                '',
                '',
                'a post carrying something other than a value leaves the stored term alone',
            ],
            [
                '30',
                '30',
                '',
                [14, 30],
                '',
                'is now one of the standard terms you offer',
                'a term offered as standard folds onto its checkbox, announced',
            ],
            [
                '45',
                '60',
                '45',
                ['14'],
                'can only be removed, not changed',
                '',
                'replacing the value is refused and nothing in the section saves',
            ],
            [
                '',
                '30',
                '',
                ['14'],
                'can only be removed, not changed',
                '',
                'entering a new value is refused and nothing in the section saves',
            ],
            [
                '30.0',
                '30.0',
                '30.0',
                ['14'],
                'which is not a usable number of days',
                '',
                'keeping an unusable value blocks the whole section save',
            ],
            ['30.0', '', '', [14], '', '', 'an unusable value can still be removed'],
            [
                'a"b',
                'a\\"b',
                'a"b',
                ['14'],
                'which is not a usable number of days',
                '',
                'a slashed post of the stored value is the same value, so it reads as keeping it',
            ],
        ];
        foreach ($cases as [$stored, $posted, $saved_custom, $saved_days, $error, $notice, $description]) {
            $gateway = self::gateway();
            $gateway->init_form_fields();
            $option_key = $gateway->get_option_key();
            $GLOBALS['__twoinc_test_options'][$option_key] = [
                'payment_terms_days' => ['14'],
                'payment_terms_custom_days' => $stored,
            ];
            $gateway->init_settings();
            $GLOBALS['__twoinc_test_admin_messages'] = [];
            $GLOBALS['__twoinc_test_admin_errors'] = [];
            $gateway->test_post_data = [$gateway->get_field_key('payment_terms_days') => ['14']];
            if ($posted !== null) {
                $gateway->test_post_data[$gateway->get_field_key('payment_terms_custom_days')] = $posted;
            }
            $gateway->process_admin_options();
            $saved = get_option($option_key, []);

            TinyAssert::same($saved_custom, $saved['payment_terms_custom_days'] ?? null, $description . ' — stored custom term');
            TinyAssert::same($saved_days, $saved['payment_terms_days'] ?? null, $description . ' — ticked terms');
            TinyAssert::same(
                $error === '',
                $GLOBALS['__twoinc_test_admin_errors'] === [],
                $description . ' — whether the save is refused'
            );
            if ($error !== '') {
                TinyAssert::true(
                    strpos(implode("\n", $GLOBALS['__twoinc_test_admin_errors']), $error) !== false,
                    $description . ' — the refusal says what to do'
                );
            }
            TinyAssert::same(
                $notice === '',
                $GLOBALS['__twoinc_test_admin_messages'] === [],
                $description . ' — whether anything is announced'
            );
            if ($notice !== '') {
                TinyAssert::true(
                    strpos(implode("\n", $GLOBALS['__twoinc_test_admin_messages']), $notice) !== false,
                    $description . ' — the announcement names the fold-in'
                );
            }
        }
    }

    /**
     * ABN-644: none of these languages puts a space before punctuation, so a translation ending "%s ." reads as a
     * stray space after the product name. Every msgstr in every catalogue is checked, one locale per case.
     */
    private static function testNoTranslationPutsASpaceBeforePunctuation(): void
    {
        $languages = dirname(__DIR__, 2) . '/languages/';
        $cases = [
            // catalogue, description
            ['twoinc-payment-gateway-es_ES.po', 'Spanish'],
            ['twoinc-payment-gateway-nb_NO.po', 'Norwegian'],
            ['twoinc-payment-gateway-nl_NL.po', 'Dutch'],
            ['twoinc-payment-gateway-sv_SE.po', 'Swedish'],
        ];
        foreach ($cases as [$catalogue, $description]) {
            $spaced = [];
            foreach (file($languages . $catalogue, FILE_IGNORE_NEW_LINES) as $number => $line) {
                if (strpos($line, 'msgstr') === 0 && preg_match('/\S[ \t]+[.,:;!?](?=\s|"$)/', $line)) {
                    $spaced[] = ($number + 1) . ': ' . $line;
                }
            }
            TinyAssert::same([], $spaced, $description . ': no space before punctuation');
        }
        TinyAssert::same(4, count(glob($languages . '*.po')), 'every catalogue is a case');
    }

    /**
     * The deprecated field's copy, in every catalogue that carries the admin locale:
     * source copy edited without the catalogues following renders English however good the
     * msgstr is, and nothing else in the suite would report it.
     */
    private static function testDeprecatedCustomTermCopyIsTranslatedInEveryLocale(): void
    {
        $languages = dirname(__DIR__, 2) . '/languages/';
        $cases = [
            [
                'Custom payment terms (days) can only be removed, not changed.',
                [
                    'nb_NO' => 'Egendefinerte betalingsvilkår (dager) kan bare fjernes, ikke endres.',
                    'nl_NL' => 'Aangepaste betalingstermijnen (dagen) kunnen alleen worden verwijderd, niet gewijzigd.',
                    'sv_SE' => 'Anpassade betalningsvillkor (dagar) kan endast tas bort, inte ändras.',
                ],
                'refusal of a changed value',
            ],
            [
                'Custom payment terms (days) holds "%s", which is not a usable number of days. Choose Remove on that field to clear it.',
                [
                    'nb_NO' => 'Egendefinerte betalingsvilkår (dager) inneholder %s, som ikke er et brukbart antall dager. Velg Fjern på feltet for å tømme det.',
                    'nl_NL' => 'Aangepaste betalingstermijnen (dagen) bevat %s, wat geen bruikbaar aantal dagen is. Kies Verwijderen bij dat veld om het te wissen.',
                    'sv_SE' => 'Anpassade betalningsvillkor (dagar) innehåller %s, vilket inte är ett användbart antal dagar. Välj Ta bort på fältet för att tömma det.',
                ],
                'refusal of an unusable value',
            ],
            [
                'Custom payment terms (days) of %s is now one of the standard terms you offer, so it has been selected under Payment terms and the custom field cleared.',
                [
                    'nb_NO' => 'Egendefinerte betalingsvilkår (dager) på %s er nå en av standardbetingelsene du tilbyr, så den er valgt under Betalingsbetingelser og det egendefinerte feltet er tømt.',
                    'nl_NL' => 'Aangepaste betalingstermijnen (dagen) van %s is nu een van de standaardtermijnen die u aanbiedt, dus deze is geselecteerd onder Betalingstermijnen en het aangepaste veld is gewist.',
                    'sv_SE' => 'Anpassade betalningsvillkor (dagar) på %s är nu ett av standardvillkoren du erbjuder, så det har valts under Betalningsvillkor och det anpassade fältet har tömts.',
                ],
                'fold-in announcement',
            ],
            [
                'Legacy setting. This offers a custom term of %s days from fulfilment. It is no longer supported and cannot be edited. Choose Remove to withdraw it, or use the payment terms above to change what you offer.',
                [
                    'nb_NO' => 'Eldre innstilling. Denne tilbyr et egendefinert vilkår på %s dager fra oppfyllelse. Den støttes ikke lenger og kan ikke redigeres. Velg Fjern for å trekke den tilbake, eller bruk betalingsvilkårene ovenfor for å endre hva du tilbyr.',
                    'nl_NL' => 'Verouderde instelling. Dit biedt een aangepaste termijn van %s dagen vanaf uitvoering. Deze wordt niet langer ondersteund en kan niet worden gewijzigd. Kies Verwijderen om deze in te trekken, of gebruik de betalingstermijnen hierboven om te wijzigen wat u aanbiedt.',
                    'sv_SE' => 'Äldre inställning. Detta erbjuder ett anpassat villkor på %s dagar från leverans. Det stöds inte längre och kan inte redigeras. Välj Ta bort för att dra tillbaka det, eller använd betalningsvillkoren ovan för att ändra vad du erbjuder.',
                ],
                'legacy help text, standard terms',
            ],
            [
                'Legacy setting. This offers a custom term of %s days after the end of the month. It is no longer supported and cannot be edited. Choose Remove to withdraw it, or use the payment terms above to change what you offer.',
                [
                    'nb_NO' => 'Eldre innstilling. Denne tilbyr et egendefinert vilkår på %s dager etter månedens slutt. Den støttes ikke lenger og kan ikke redigeres. Velg Fjern for å trekke den tilbake, eller bruk betalingsvilkårene ovenfor for å endre hva du tilbyr.',
                    'nl_NL' => 'Verouderde instelling. Dit biedt een aangepaste termijn van %s dagen na het einde van de maand. Deze wordt niet langer ondersteund en kan niet worden gewijzigd. Kies Verwijderen om deze in te trekken, of gebruik de betalingstermijnen hierboven om te wijzigen wat u aanbiedt.',
                    'sv_SE' => 'Äldre inställning. Detta erbjuder ett anpassat villkor på %s dagar efter månadens slut. Det stöds inte längre och kan inte redigeras. Välj Ta bort för att dra tillbaka det, eller använd betalningsvillkoren ovan för att ändra vad du erbjuder.',
                ],
                'legacy help text, end-of-month terms',
            ],
        ];
        foreach ($cases as [$msgid, $expected, $description]) {
            TinyAssert::true(
                strpos(
                    (string) file_get_contents($languages . 'twoinc-payment-gateway.pot'),
                    // A catalogue msgid escapes its quotes; the source string does not.
                    addcslashes($msgid, '"\\')
                ) !== false,
                "the .pot is missing the $description — regenerate it"
            );
            foreach ($expected as $locale => $translation) {
                TinyAssert::same(
                    $translation,
                    self::poTranslation(
                        (string) file_get_contents($languages . 'twoinc-payment-gateway-' . $locale . '.po'),
                        $msgid
                    ),
                    "the $locale catalogue does not pair the $description with its translation"
                );
                TinyAssert::true(
                    strpos(
                        (string) file_get_contents($languages . 'twoinc-payment-gateway-' . $locale . '.mo'),
                        $translation
                    ) !== false,
                    "the compiled $locale catalogue predates the $description — recompile with msgfmt"
                );
            }
        }
    }

    /**
     * The chip strip's buyer-facing copy, in EVERY catalogue the plugin ships.
     * es_ES is thinner than the other three, so a string added to the checkout reaches it
     * only if somebody puts it there — and a Spanish shop then reads English beside a
     * Spanish PrestaShop shop, with nothing else in the suite reporting it.
     */
    private static function testChipCopyIsTranslatedInEveryLocale(): void
    {
        $languages = dirname(__DIR__, 2) . '/languages/';
        $cases = [
            [
                '%s days',
                [
                    'es_ES' => '%s días',
                    'nb_NO' => '%s dager',
                    'nl_NL' => '%s dagen',
                    'sv_SE' => '%s dagar',
                ],
                'chip text under standard terms',
            ],
            [
                'Selected payment terms',
                [
                    'es_ES' => 'Condiciones de pago seleccionadas',
                    'nb_NO' => 'Valgte betalingsvilkår',
                    'nl_NL' => 'Gewenste betaaltermijn',
                    'sv_SE' => 'Valda betalningsvillkor',
                ],
                'heading that names the chip group',
            ],
            [
                'EOM+%s',
                [
                    'es_ES' => 'EOM+%s',
                    'nb_NO' => 'EOM+%s',
                    'nl_NL' => 'EOM+%s',
                    'sv_SE' => 'EOM+%s',
                ],
                'chip text under end-of-month terms',
            ],
            [
                'EOM+%s: pay %s days after the end of the month',
                [
                    'es_ES' => 'EOM+%s: pague %s días después del final del mes',
                    'nb_NO' => 'EOM+%s: betal %s dager etter månedens slutt',
                    'nl_NL' => 'EOM+%s: betaal %s dagen na het einde van de maand',
                    'sv_SE' => 'EOM+%s: betala %s dagar efter månadens slut',
                ],
                'end-of-month chip name',
            ],
            [
                'EOM+%1$s: pay %1$s days after the end of the month, plus a %2$s surcharge',
                [
                    'es_ES' => 'EOM+%1$s: pague %1$s días después del final del mes, más un recargo de %2$s',
                    'nb_NO' => 'EOM+%1$s: betal %1$s dager etter månedens slutt, pluss %2$s i tillegg',
                    'nl_NL' => 'EOM+%1$s: betaal %1$s dagen na het einde van de maand, plus %2$s toeslag',
                    'sv_SE' => 'EOM+%1$s: betala %1$s dagar efter månadens slut, plus %2$s i avgift',
                ],
                'end-of-month chip name stating the surcharge',
            ],
        ];
        foreach ($cases as [$msgid, $expected, $description]) {
            TinyAssert::true(
                strpos(
                    (string) file_get_contents($languages . 'twoinc-payment-gateway.pot'),
                    addcslashes($msgid, '"\\')
                ) !== false,
                "the .pot is missing the $description — regenerate it"
            );
            foreach ($expected as $locale => $translation) {
                TinyAssert::same(
                    $translation,
                    self::poTranslation(
                        (string) file_get_contents($languages . 'twoinc-payment-gateway-' . $locale . '.po'),
                        $msgid
                    ),
                    "the $locale catalogue does not pair the $description with its translation"
                );
                TinyAssert::true(
                    strpos(
                        (string) file_get_contents($languages . 'twoinc-payment-gateway-' . $locale . '.mo'),
                        $translation
                    ) !== false,
                    "the compiled $locale catalogue predates the $description — recompile with msgfmt"
                );
            }
        }
    }

    /**
     * Every write to the settings row is held to remove-or-keep, not just the admin
     * form's: the REST settings endpoint runs none of the gateway's own field validators.
     */
    private static function testDeprecatedCustomTermWriteGuardHoldsEverySettingsWrite(): void
    {
        $cases = [
            ['45', '60', '45', 'a different term is refused and the stored one stands'],
            ['', '30', '', 'a value written where none was stored is refused'],
            ['45', '', '', 'removal is written through'],
            ['45', '45', '45', 'the same value is written through'],
            ['45', null, '45', 'a write that omits the row leaves the stored term alone'],
            ['0030', '30', '0030', 'the same term written differently is still a change'],
            ['45', [], '45', 'a row written as something other than a value is not a removal'],
        ];
        // The suite never loads the plugin file, and the option stub applies no filters, so the
        // registration is asserted against the source it lives in.
        TinyAssert::true(
            strpos(
                (string) file_get_contents(dirname(__DIR__, 2) . '/tillit-payment-gateway.php'),
                "add_filter('pre_update_option', ['WC_Twoinc', 'keep_stored_custom_payment_term'], 10, 3);"
            ) !== false,
            'the guard must be registered on every write to the settings row'
        );
        foreach ($cases as [$stored, $incoming, $expected, $description]) {
            $value = ['title' => 'edited'];
            if ($incoming !== null) {
                $value['payment_terms_custom_days'] = $incoming;
            }
            $option = 'woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings';
            $guarded = WC_Twoinc::keep_stored_custom_payment_term(
                $value,
                $option,
                ['payment_terms_custom_days' => $stored]
            );
            TinyAssert::same(
                $value,
                WC_Twoinc::keep_stored_custom_payment_term(
                    $value,
                    'woocommerce_other_gateway_settings',
                    ['payment_terms_custom_days' => $stored]
                ),
                $description . ' — and another plugin\'s settings row is left alone'
            );

            TinyAssert::same($expected, $guarded['payment_terms_custom_days'] ?? '', $description);
            TinyAssert::same('edited', $guarded['title'], $description . ' — and every sibling field is written as posted');
        }

        // A fresh install has no settings row, so there is nothing to keep and nothing to plant.
        $fresh = [
            ['30', '', 'a value written where no row exists at all is refused'],
            ['', '', 'an empty row is written through'],
        ];
        foreach ($fresh as [$incoming, $expected, $description]) {
            $guarded = WC_Twoinc::keep_stored_custom_payment_term(
                ['payment_terms_custom_days' => $incoming],
                'woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings',
                false
            );

            TinyAssert::same($expected, $guarded['payment_terms_custom_days'], $description);
        }
    }

    /**
     * An unresolvable offered set matches nothing rather than everything, so an
     * API outage cannot delete a value carried in by an upgrade.
     */
    private static function testDeprecatedCustomTermFoldsInOnlyAgainstAResolvedOfferedSet(): void
    {
        $cases = [
            [[14, 30], '', [14, 30], true, 'a term the record offers folds onto its checkbox'],
            [[], '30', [14], false, 'an unresolvable offered set leaves the stored term standing'],
            [[14, 60], '30', [14], false, 'a record that does not offer the term leaves it standing'],
        ];
        foreach ($cases as [$offered, $saved_custom, $saved_days, $announced, $description]) {
            $gateway = self::offeredTermsGateway($offered);
            $gateway->init_form_fields();
            $option_key = $gateway->get_option_key();
            $GLOBALS['__twoinc_test_options'][$option_key] = [
                'payment_terms_days' => ['14'],
                'payment_terms_custom_days' => '30',
            ];
            $gateway->init_settings();
            $GLOBALS['__twoinc_test_admin_messages'] = [];
            $GLOBALS['__twoinc_test_admin_errors'] = [];
            $gateway->test_post_data = [
                $gateway->get_field_key('payment_terms_days') => ['14'],
                $gateway->get_field_key('payment_terms_custom_days') => '30',
            ];
            $gateway->process_admin_options();
            $saved = get_option($option_key, []);

            TinyAssert::same($saved_custom, $saved['payment_terms_custom_days'] ?? null, $description . ' — stored custom term');
            TinyAssert::same($saved_days, $saved['payment_terms_days'] ?? null, $description . ' — ticked terms');
            TinyAssert::same($announced, $GLOBALS['__twoinc_test_admin_messages'] !== [], $description . ' — whether it is announced');
            TinyAssert::same([], $GLOBALS['__twoinc_test_admin_errors'], $description . ' — nothing is refused');
        }
    }

    private static function offeredTermsGateway(array $offered): WC_Twoinc
    {
        return new class ($offered) extends WC_Twoinc {
            private $offered;

            public function __construct($offered)
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
                $this->offered = $offered;
            }

            public function get_merchant_available_terms(): array
            {
                return $this->offered;
            }
        };
    }

    /**
     * The empty option is what lets an admin leave the term to the checkout's
     * resolver; without it the select can only name a day count and posts one
     * on every save.
     */
    private static function testDefaultTermOptionsLeadWithAutomatic(): void
    {
        $cases = [
            // PHP casts a numeric-string array key to an int; the empty one stays a string.
            [['14', '30'], [14, 30, 60], ['', 14, 30], 'the empty option comes first, ahead of every offered term'],
            [['14', '30'], [], [''], 'an unresolved backend list still offers the empty option'],
            [[], [14, 30], [''], 'nothing ticked still offers the empty option'],
        ];

        foreach ($cases as [$ticked, $backend, $expected, $description]) {
            $gateway = self::validationGateway(['payment_terms_days' => $ticked], $backend);
            $method = new ReflectionMethod($gateway, 'get_offered_payment_term_options');
            $method->setAccessible(true);

            TinyAssert::same($expected, array_keys($method->invoke($gateway)), $description);
        }
    }

    private static function testDefaultTermCoercedToOfferedSet(): void
    {
        $gateway = self::gateway();
        $terms_key = $gateway->get_field_key('payment_terms_days');
        $custom_key = $gateway->get_field_key('payment_terms_custom_days');
        // Seeded so a case can prove the validator does NOT reach for it.
        $due_option = WC_Twoinc_Brand::prefixed_name('merchant_due_in_days');

        $cases = [
            [['30', '60'], null, 0, '60', '60', 'a posted default within the offered set is kept verbatim'],
            [['30', '60'], null, 0, '90', '', 'a default no longer offered is stored empty, never repointed'],
            [['14', '30', '90'], null, 90, '60', '', "not even the merchant's own default term is synthesised here"],
            [['60'], '45', 0, '45', '45', 'the custom day joins the offered set and can become the default'],
            [['60'], '45', 0, '', '', 'an empty post is not an offered term either'],
            [['60'], '45', 0, '14', '', 'an unofferable posted default is stored empty'],
        ];

        foreach ($cases as [$ticked, $custom, $merchant_default, $posted, $expected, $description]) {
            $_POST[$terms_key] = $ticked;
            if ($custom === null) {
                unset($_POST[$custom_key]);
            } else {
                $_POST[$custom_key] = $custom;
            }
            $GLOBALS['__twoinc_test_options'][$due_option] = $merchant_default;

            TinyAssert::same(
                $expected,
                $gateway->validate_default_payment_term_field('default_payment_term', $posted),
                $description
            );
        }

        unset($_POST[$terms_key], $_POST[$custom_key], $GLOBALS['__twoinc_test_options'][$due_option]);
    }

    /**
     * The fee the basket carries and the term the order is booked on must be
     * the same term. The hidden checkout field follows a chip the
     * moment the buyer moves to it, while the session follows it a round trip
     * later, so a fee resolved from the session alone charges the term the
     * buyer left. The blocks checkout prices the order before its payment_data
     * reaches $_POST, so its posted chip is held from the Store API request.
     */
    private static function testCartFeeAndOrderPayloadChargeTheSameTerm(): void
    {
        $gateway = new class extends WC_Twoinc {
            public array $quoted_terms = [];

            public function __construct()
            {
            }

            public function get_option($key, $empty_value = null)
            {
                $options = [
                    'surcharge_type' => 'percentage',
                    'payment_terms_days' => [30, 60],
                    'surcharge_grid' => [30 => ['percentage' => 1.0], 60 => ['percentage' => 4.0]],
                ];
                return $options[$key] ?? $empty_value ?? '';
            }

            public function get_merchant_available_terms(): array
            {
                return [30, 60];
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                $this->quoted_terms[] = $payload['order_terms']['duration_days'] ?? null;
                return ['response' => ['code' => 200], 'body' => json_encode(['buyer_fee_share' => '7.00', 'currency' => 'EUR'])];
            }
        };

        $store_api_checkout = static function (string $route, array $payment_data) {
            return new class ($route, $payment_data) {
                private string $route;
                private array $payment_data;

                public function __construct(string $route, array $payment_data)
                {
                    $this->route = $route;
                    $this->payment_data = $payment_data;
                }

                public function get_method(): string
                {
                    return 'POST';
                }

                public function get_route(): string
                {
                    return $this->route;
                }

                public function get_param($key)
                {
                    return $key === 'payment_data' ? $this->payment_data : null;
                }
            };
        };

        $posts_60 = [['key' => WC_Twoinc_Payment_Terms::TERM_FIELD, 'value' => '60']];
        // [term held for the buyer, classic form post, Store API route, its payment_data, description]
        $cases = [
            [30, '60', null, null, 'a classic submit posting 60 over a held 30'],
            [30, null, '/wc/store/v1/checkout', $posts_60, 'a blocks submit whose payment_data posts 60 over a held 30'],
            [30, null, '/wc/store/v1/Checkout', $posts_60, 'a blocks submit to the route in other letter case, which WordPress also serves'],
        ];
        $saved_post = $_POST;
        $saved_transients = $GLOBALS['__twoinc_test_transients'] ?? [];
        foreach ($cases as [$held, $form_term, $route, $payment_data, $description]) {
            $gateway->quoted_terms = [];
            $GLOBALS['__twoinc_test_transients'] = []; // each case must reach the pricing call, not the last case's quote
            self::withGatewayInstance($gateway, static function () use ($gateway, $held, $form_term, $route, $payment_data, $store_api_checkout, $description) {
                WC_Twoinc_Payment_Terms::reset_fee_cache();
                WC()->session = new StubSession();
                WC()->session->set('chosen_payment_method', $gateway->id);
                if ($held !== null) {
                    WC_Twoinc_Buyer_State::set(WC_Twoinc_Buyer_State::TERM, $held);
                }
                WC()->customer = new StubCustomer('NO');
                if ($form_term !== null) {
                    $_POST[WC_Twoinc_Payment_Terms::TERM_FIELD] = $form_term;
                }
                if ($payment_data !== null) {
                    $passed = WC_Twoinc_Payment_Terms::hold_store_api_checkout_term(null, null, $store_api_checkout($route, $payment_data));
                    TinyAssert::same(null, $passed, "the Store API response must pass through: {$description}");
                }

                // The route prices the cart first; only then does WooCommerce put payment_data in $_POST for process_payment.
                WC_Twoinc_Payment_Terms::apply_cart_fee(new StubFeeCart());
                if ($payment_data !== null) {
                    $_POST = array_column($payment_data, 'value', 'key');
                }
                $payload = WC_Twoinc_Payment_Terms::get_order_payload_terms($gateway, new StubOrder());

                TinyAssert::same([60], $gateway->quoted_terms, "the cart fee must be quoted for the posted term: {$description}");
                TinyAssert::same(60, $payload['terms']['duration_days'], "the order must be booked on the posted term: {$description}");
            });
            $_POST = $saved_post;
        }
        $GLOBALS['__twoinc_test_transients'] = $saved_transients;
    }

    /**
     * The chip copy the browser renders has to name the term type. An
     * end-of-month term falls due that many days after the end of the month,
     * so the bare day count states the wrong due date for it, and the
     * accessible name has to contain the visible token WCAG 2.5.3 requires.
     */
    private static function testChipCopyStatesTheTermType(): void
    {
        $make_gateway = static function (string $type) {
            return new class ($type) extends WC_Twoinc {
                public $enabled = 'yes';
                public $options;

                public function __construct($type)
                {
                    $this->id = WC_Twoinc_Brand::get('gateway_id');
                    $this->options = [
                        'api_key' => 'key',
                        'merchant_id' => '42',
                        'payment_terms_type' => $type,
                        'payment_terms_days' => [30],
                    ];
                }

                public function get_twoinc_checkout_host()
                {
                    return 'https://api.example';
                }

                public function get_option($key, $empty_value = null)
                {
                    return $this->options[$key] ?? $empty_value ?? '';
                }

                public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
                {
                    if (strpos($endpoint, 'verify_api_key') !== false) {
                        return ['response' => ['code' => 200], 'body' => json_encode(['id' => '42'])];
                    }
                    return [
                        'response' => ['code' => 200],
                        'body' => json_encode(['id' => '42', 'available_terms' => [30]]),
                    ];
                }
            };
        };

        $GLOBALS['__twoinc_test_is_checkout'] = true;
        foreach ([['end_of_month', true, 'a legacy end-of-month shop'], ['standard', false, 'a standard shop']] as [$type, $eom, $case]) {
            $GLOBALS['__twoinc_test_transients'] = [];
            WC_Twoinc::reset_merchant_record_memo();

            ob_start();
            (new WC_Twoinc_Checkout($make_gateway($type)))->inject_cart_details();
            $printed = (string) ob_get_clean();

            $decoded = json_decode((string) preg_replace('#^<script>window\.twoinc = (.*);</script>$#s', '$1', trim($printed)), true);
            $copy = $decoded['payment_terms'] ?? [];

            TinyAssert::same($eom, $copy['eom'] ?? null, $case . ' publishes whether the term is end of month');
            // A lone chip reads exactly as one of several does, so there is no
            // second template for it to diverge through.
            foreach (['single_label', 'single_label_eom'] as $key) {
                TinyAssert::true(
                    !array_key_exists($key, $copy),
                    $case . ' publishes no sole-term text override: ' . $key
                );
            }
            // The fee sentence numbers its placeholders because two different
            // values go in; compared against the token on the shared `%s` form.
            foreach (['eom_explainer', 'eom_explainer_fee'] as $key) {
                $sentence = str_replace(['%1$s', '%2$s'], '%s', (string) ($copy[$key] ?? ''));
                TinyAssert::true(
                    strpos($sentence, (string) ($copy['days_label_eom'] ?? 'missing')) === 0,
                    $case . ' spells the token out starting with the token itself: ' . $key
                );
            }
            // The browser substitutes the amount, so its placeholder has to survive.
            TinyAssert::true(
                strpos((string) ($copy['eom_explainer_fee'] ?? ''), '%2$s') !== false,
                $case . ' leaves the amount for the browser to substitute'
            );
        }
        unset($GLOBALS['__twoinc_test_is_checkout'], $GLOBALS['__twoinc_test_transients']);
    }

    private static function testOrderPayloadCarriesSelectedTermOnly(): void
    {
        $gateway = self::termsGateway(['payment_terms_days' => ['14', '30', '60', '90']]);
        $_POST[WC_Twoinc_Payment_Terms::TERM_FIELD] = '60';

        $payment_terms = WC_Twoinc_Payment_Terms::get_order_payload_terms($gateway, new StubOrder());
        $body = WC_Twoinc_Helper::compose_twoinc_order(
            new StubOrder(),
            'test-order-reference',
            '912345678',
            '',
            '',
            '',
            [],
            '',
            '',
            '',
            '',
            '',
            '',
            false,
            $payment_terms
        );

        TinyAssert::same(['type' => 'NET_TERMS', 'duration_days' => 60], $body['terms']);
        TinyAssert::same(false, array_key_exists('available_terms', $body), 'the create-order request does not define available_terms');
    }

    private static function testPaymentTermsInvalidPostFallsBackToDefault(): void
    {
        $gateway = self::termsGateway(['payment_terms_days' => ['30', '60'], 'default_payment_term' => '30']);
        $_POST[WC_Twoinc_Payment_Terms::TERM_FIELD] = '17';

        $payment_terms = WC_Twoinc_Payment_Terms::get_order_payload_terms($gateway, new StubOrder());
        TinyAssert::same(30, $payment_terms['terms']['duration_days']);
    }

    private static function testPaymentTermsDisabledMeansNoPayloadTerms(): void
    {
        // No terms configured: empty offer → no payload terms (backend default)
        $gateway = self::termsGateway([]);
        TinyAssert::same(null, WC_Twoinc_Payment_Terms::get_order_payload_terms($gateway, new StubOrder()));

        // And the composed body carries no terms keys at all
        $body = self::composeOrder();
        TinyAssert::same(false, array_key_exists('terms', $body));
        TinyAssert::same(false, array_key_exists('available_terms', $body));
    }

    /**
     * Gateway fake whose make_request returns canned responses keyed by
     * endpoint prefix (the sole-trader logic talks to the registry +
     * delegation endpoints through it).
     */
    private static function soleTraderGateway(array $options, array $responses): WC_Twoinc
    {
        return new class ($options, $responses) extends WC_Twoinc {
            private $options;
            private $responses;
            public $requests = [];

            public function __construct($options, $responses)
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
                $this->options = $options;
                $this->responses = $responses;
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                $this->requests[] = $endpoint;
                foreach ($this->responses as $prefix => $response) {
                    if (strpos($endpoint, $prefix) === 0) {
                        return $response;
                    }
                }
                return new WP_Error();
            }
        };
    }

    private static function registryOk(array $types): array
    {
        return [
            'response' => ['code' => 200],
            'body' => json_encode(['supported_company_types' => $types]),
        ];
    }

    private static function testSoleTraderAvailableWhenRegistryListsIt(): void
    {
        $gateway = self::soleTraderGateway([], [
            '/registry/v1/supported-company-types/' => self::registryOk(['SOLE_TRADER']),
        ]);
        TinyAssert::true(WC_Twoinc_Sole_Trader::is_available($gateway, 'GB'));
        // Lowercase input normalises to the same country
        WC_Twoinc_Sole_Trader::reset_cache();
        TinyAssert::true(WC_Twoinc_Sole_Trader::is_available($gateway, 'gb'));
    }

    /**
     * Run the token-minting wc-ajax handler with $gateway installed as the
     * gateway singleton, and return the recorded JSON response.
     */
    private static function runTokensHandler($gateway, string $enabled = 'yes'): array
    {
        $gateway->enabled = $enabled;
        $prop = new ReflectionProperty(WC_Twoinc::class, 'instance');
        $prop->setAccessible(true);
        $prop->setValue(null, $gateway);
        $GLOBALS['__twoinc_test_ajax_json'] = null;
        // A wc-ajax request always carries the shopper's session, which keys the mint.
        WC()->session = WC()->session ?? new StubSession();
        try {
            WC_Twoinc_Sole_Trader::ajax_tokens();
        } finally {
            $prop->setValue(null, null);
        }
        return $GLOBALS['__twoinc_test_ajax_json'];
    }

    /** Gateway that would happily mint if it were ever asked to. */
    private static function tokenMintingGateway(array $types, array $options = []): WC_Twoinc
    {
        return self::soleTraderGateway($options, [
            '/registry/v1/supported-company-types/' => self::registryOk($types),
            '/registry/v1/delegation' => [
                'response' => ['code' => 200],
                'headers' => ['two-delegated-authority-token' => 'reg-token'],
            ],
            '/autofill/v1/delegation' => [
                'response' => ['code' => 200],
                'headers' => ['two-delegated-authority-token' => 'autofill-token'],
            ],
        ]);
    }

    /**
     * TWO-40 eager mint: minting is unconditional — no country/merchant
     * gate. The registry's company-search coverage is the same set for
     * every merchant, so a per-country check here gated nothing real.
     */
    private static function testSoleTraderTokensMintedRegardlessOfCountry(): void
    {
        $cases = [
            [[], 'GB', 'registry lists nothing for the posted country'],
            [['SOLE_TRADER'], 'NO', 'registry lists it for the posted country'],
        ];
        foreach ($cases as [$types, $country, $description]) {
            WC_Twoinc_Sole_Trader::reset_cache();
            $gateway = self::tokenMintingGateway($types);
            $_REQUEST = ['country' => $country];
            $response = self::runTokensHandler($gateway);
            $_REQUEST = [];
            TinyAssert::true($response['success'], $description);
        }
    }

    /**
     * A missing country no longer blocks the mint — mint_tokens() itself
     * carries no country, and there is no gate to check it against.
     */
    private static function testSoleTraderTokensMintedWithNoCountryPosted(): void
    {
        $gateway = self::tokenMintingGateway(['SOLE_TRADER']);
        $_REQUEST = [];
        $response = self::runTokensHandler($gateway);
        $_REQUEST = [];
        TinyAssert::true($response['success']);
        TinyAssert::same('', $response['data']['country']);
    }

    private static function testSoleTraderTokensMintedForCapableCountry(): void
    {
        $gateway = self::tokenMintingGateway(['SOLE_TRADER'], ['checkout_env' => 'production']);
        $_REQUEST = ['country' => 'GB'];
        $response = self::runTokensHandler($gateway);
        $_REQUEST = [];
        TinyAssert::true($response['success']);
        TinyAssert::same('reg-token', $response['data']['delegation_token']);
        TinyAssert::same('autofill-token', $response['data']['autofill_token']);
        TinyAssert::same(
            'https://checkout.two.inc/soletrader/signup',
            $response['data']['signup_url']
        );
        TinyAssert::same('GB', $response['data']['country']);
    }

    private static function testSoleTraderTokensNeverPublishTheFirewallToken(): void
    {
        // Default state: the firewall sits on the merchant's own egress, which a
        // buyer's browser never crosses, so nothing it can read may carry an
        // unflagged header — not even with one configured.
        WC_Twoinc_Sole_Trader::reset_cache();
        $gateway = self::tokenMintingGateway(['SOLE_TRADER'], ['custom_headers' => [
            ['name' => 'X-WAF-TOKEN', 'value' => 'waf-token-1', 'send_from_browser' => 'no'],
        ]]);
        $_REQUEST = ['country' => 'GB'];
        $response = self::runTokensHandler($gateway);
        $_REQUEST = [];

        TinyAssert::true($response['success']);
        TinyAssert::true(
            strpos(json_encode($response), 'waf-token-1') === false,
            'the minted-token response must not publish an unflagged header'
        );
    }

    private static function testSoleTraderTokensPublishTheFirewallTokenOnlyWhenOptedIn(): void
    {
        $cases = [
            ['yes', 'waf-token-1', ['X-WAF-TOKEN' => 'waf-token-1'], 'the opted-in merchant gets the header with the minted pair'],
            ['no', 'waf-token-1', null, 'the default keeps a configured header off the page'],
            ['yes', 'a"b\'c\\d', ['X-WAF-TOKEN' => 'a"b\'c\\d'], 'quotes and backslashes cross to the page unescaped'],
            ['yes', "waf\r\ntoken", null, 'a stored newline-bearing row is dropped, not repaired'],
        ];
        foreach ($cases as [$optIn, $configured, $expected, $description]) {
            WC_Twoinc_Sole_Trader::reset_cache();
            $gateway = self::tokenMintingGateway(['SOLE_TRADER'], [
                'custom_headers' => [
                    ['name' => 'X-WAF-TOKEN', 'value' => $configured, 'send_from_browser' => $optIn],
                ],
            ]);
            $_REQUEST = ['country' => 'GB'];
            $response = self::runTokensHandler($gateway);
            $_REQUEST = [];

            TinyAssert::true($response['success']);
            TinyAssert::same($expected, $response['data']['custom_headers'] ?? null, $description);
        }
    }

    /** Only the flagged rows reach the page; the rest stay server-side. */
    private static function testSoleTraderTokensPublishOnlyFlaggedHeaderRows(): void
    {
        WC_Twoinc_Sole_Trader::reset_cache();
        $gateway = self::tokenMintingGateway(['SOLE_TRADER'], ['custom_headers' => [
            ['name' => 'X-WAF-TOKEN', 'value' => 'waf-token-1', 'send_from_browser' => 'yes'],
            ['name' => 'X-Server-Only', 'value' => 'server-secret', 'send_from_browser' => 'no'],
            ['name' => 'X-Tenant', 'value' => 'tenant-7', 'send_from_browser' => 'yes'],
        ]]);
        $_REQUEST = ['country' => 'GB'];
        $response = self::runTokensHandler($gateway);
        $_REQUEST = [];

        TinyAssert::same(
            ['X-WAF-TOKEN' => 'waf-token-1', 'X-Tenant' => 'tenant-7'],
            $response['data']['custom_headers'] ?? null,
            'only the browser-flagged rows are published'
        );
        TinyAssert::true(
            strpos(json_encode($response), 'server-secret') === false,
            'an unflagged row must never reach the page'
        );
    }

    /** PDEV-4669: echoed country is normalised to the ISO code the hosted signup expects. */
    private static function testSoleTraderTokensEchoNormalisedCountry(): void
    {
        $gateway = self::tokenMintingGateway(['SOLE_TRADER']);
        $_REQUEST = ['country' => ' gb '];
        $response = self::runTokensHandler($gateway);
        $_REQUEST = [];
        TinyAssert::true($response['success']);
        TinyAssert::same('GB', $response['data']['country']);
    }

    /**
     * WooCommerce renders form_fields in array order, and a `type => title`
     * entry opens a section that runs until the next one. So "which section
     * is this field in" is answered by walking the array and taking the last
     * title seen before the field — assert that, not just key presence
     * (TWO-25283).
     */
    private static function testSkipConfirmAuthRendersUnderDebugOptions(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }
        };
        $gateway->init_form_fields();

        $section = null;
        $sections = [];
        foreach ($gateway->form_fields as $name => $field) {
            if (isset($field['type']) && $field['type'] === 'title') {
                $section = $name;
                continue;
            }
            $sections[$name] = $section;
        }

        TinyAssert::same(
            'section_diagnostics',
            $sections['skip_confirm_auth'] ?? null,
            'skip_confirm_auth must render under the Diagnostics heading'
        );
        // Sanity on the walker itself, not on this field: if it reported
        // 'section_diagnostics' for everything the assertion above would pass
        // vacuously, so pin one field known to live in another section.
        TinyAssert::same(
            'section_checkout_fields',
            $sections['display_tooltips'] ?? null,
            'walker sanity check: display_tooltips is expected in the checkout '
                . 'fields group — if that field was deliberately moved, repoint '
                . 'this assertion at another non-diagnostics field'
        );
        // And the option stays off by default wherever it is rendered.
        TinyAssert::same('no', $gateway->form_fields['skip_confirm_auth']['default']);
    }

    /**
     * disable_ssl_verify was moved out of General into Diagnostics
     * (TWO-25386 follow-up) — assert the section it actually renders under,
     * using the same array-walk approach as
     * testSkipConfirmAuthRendersUnderDebugOptions, rather than just checking
     * key presence.
     */
    private static function testDisableSslVerifyRendersUnderDiagnostics(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }
        };
        $gateway->init_form_fields();

        $section = null;
        $sections = [];
        foreach ($gateway->form_fields as $name => $field) {
            if (isset($field['type']) && $field['type'] === 'title') {
                $section = $name;
                continue;
            }
            $sections[$name] = $section;
        }

        TinyAssert::same(
            'section_diagnostics',
            $sections['disable_ssl_verify'] ?? null,
            'disable_ssl_verify must render under the Diagnostics heading'
        );
        // Sanity on the walker itself, pin one field known to stay in General.
        TinyAssert::same(
            'section_general',
            $sections['api_key'] ?? null,
            'walker sanity check: api_key is expected in the General group'
        );
    }

    /**
     * The header table lives in Diagnostics next to trusted_proxies — an
     * advanced/support-facing field, not a first-run setup one.
     */
    private static function testCustomHeadersRenderUnderDiagnostics(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }
        };
        $gateway->init_form_fields();

        $section = null;
        $sections = [];
        foreach ($gateway->form_fields as $name => $field) {
            if (isset($field['type']) && $field['type'] === 'title') {
                $section = $name;
                continue;
            }
            $sections[$name] = $section;
        }

        TinyAssert::same(
            'section_diagnostics',
            $sections['custom_headers'] ?? null,
            'custom_headers must render under the Diagnostics heading'
        );
        // The two keys it replaced are gone from the form entirely.
        TinyAssert::same(null, $sections['firewall_token'] ?? null);
        TinyAssert::same(null, $sections['firewall_token_browser'] ?? null);
    }

    /**
     * vendor_name's caption and help text (TWO-25386 follow-up) — the field
     * carries no default/config behaviour to pin, so this asserts only the
     * copy: an accurate caption and a description explaining that the value
     * is sent verbatim on order create/edit requests to identify the site.
     */
    private static function testVendorNameFieldHasCaptionAndHelpText(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }
        };
        $gateway->init_form_fields();
        $field = $gateway->form_fields['vendor_name'] ?? [];

        TinyAssert::same('Vendor name (optional)', $field['title'] ?? null);
        TinyAssert::true(
            isset($field['description']) && $field['description'] !== '',
            'vendor_name must have help text explaining what it does'
        );
    }

    /**
     * TWO-25386 brand-name sweep: a batch of admin settings descriptions
     * (vendor_name, fulfilment_trigger_statuses, enable_tax_subtotals) used
     * to hardcode the literal "Two" instead of interpolating the brand's
     * product name, same defect class as testApiKeyNoticesUseOverlayProductNameNotTwo.
     * A white-label overlay would have had its own copy tell the merchant
     * to contact "Two" instead of the overlay brand.
     */
    private static function testFormFieldDescriptionsUseOverlayProductNameNotTwo(): void
    {
        self::useTestbrand();

        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }
        };
        $gateway->init_form_fields();

        // enable_tax_subtotals names no brand since TWO-26340: its help text is the other plugins'.
        foreach (['vendor_name', 'fulfilment_trigger_statuses'] as $key) {
            $description = $gateway->form_fields[$key]['description'] ?? '';
            TinyAssert::true(
                strpos($description, 'Testbrand') !== false,
                "$key description must name the overlay brand, got: $description"
            );
            TinyAssert::true(
                strpos($description, 'Two') === false,
                "$key description must not name Two, got: $description"
            );
        }
    }

    /**
     * A merchant who enabled the option keeps it after the section move.
     * WC_Settings_API keeps every field in ONE serialised option row keyed by
     * field name and stores nothing for `title` fields, so section membership
     * is presentation only — this seeds the row the way an upgraded install
     * has it and reads it back through the same get_option() call the
     * confirmation callback makes (TWO-25283).
     *
     * What it pins is the read: the stored 'yes' reaches the caller, and a
     * shop that never touched the key still gets the 'no' default, which only
     * resolves while the field is declared. It cannot prove the section move
     * is what preserved the value — no code path stores or reads the section —
     * so a rename or an accidental drop of the field is the failure it
     * actually catches.
     */
    private static function testSkipConfirmAuthStoredValueSurvivesSectionMove(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }
        };
        $gateway->init_form_fields();
        $key = $gateway->get_option_key();

        // Section headings are pure presentation: they declare no stored
        // value, so which one a field sits under cannot reach the row.
        TinyAssert::same('title', $gateway->form_fields['section_diagnostics']['type']);
        TinyAssert::same(false, array_key_exists('default', $gateway->form_fields['section_diagnostics']));

        $GLOBALS['__twoinc_test_options'][$key] = ['skip_confirm_auth' => 'yes', 'api_key' => 'keep-me'];
        $gateway->init_settings();
        TinyAssert::same('yes', $gateway->get_option('skip_confirm_auth'));

        // A shop that never touched it resolves the field default instead.
        $GLOBALS['__twoinc_test_options'][$key] = ['api_key' => 'keep-me'];
        $gateway->init_settings();
        TinyAssert::same('no', $gateway->get_option('skip_confirm_auth'));

        // And the dead-key sweeper must not start treating it as removed.
        $GLOBALS['__twoinc_test_options'][$key] = ['skip_confirm_auth' => 'yes', 'api_key' => 'keep-me'];
        $gateway->init_settings();
        $drop = new ReflectionMethod(WC_Twoinc::class, 'drop_removed_settings');
        // Required below 8.1, where reflection still honours visibility.
        // Unconditional to match the file's ten other call sites: gating only
        // this one would not make the suite deprecation-clean on 8.5 and would
        // read as if it did. CI's top rung is 8.4.
        $drop->setAccessible(true);
        $drop->invoke($gateway);
        TinyAssert::same(
            ['skip_confirm_auth' => 'yes', 'api_key' => 'keep-me'],
            $GLOBALS['__twoinc_test_options'][$key]
        );

        unset($GLOBALS['__twoinc_test_options'][$key]);
    }

    /**
     * The new label and description ship translated in every locale the repo
     * carries. Asserted against the COMPILED .mo, not the .po, for the reason
     * the tagline test spells out: WordPress reads only the .mo, and both ways
     * this silently reverts to English on a translated shop — a forgotten
     * msgfmt, or a fuzzy marker, which msgfmt drops — are invisible in the .po
     * text (TWO-25283).
     */
    private static function testSkipConfirmAuthCopyIsTranslatedInEveryLocale(): void
    {
        $languages = dirname(__DIR__, 2) . '/languages/';

        // Read the msgids off the live field rather than retyping them: the
        // regression this exists to catch is the source copy being edited
        // without the catalogues being regenerated, and a hardcoded copy of
        // the literal cannot see that. __() is stubbed to identity here, so
        // form_fields carries the untranslated source string.
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }
        };
        $gateway->init_form_fields();
        //
        // The cost of reading them rather than retyping them: the pair moving
        // together in the WRONG direction is now invisible here — a clause
        // dropped from the source and from all three msgstrs still passes.
        // Nothing pins the copy's content; that is a review job.
        $field = $gateway->form_fields['skip_confirm_auth'] ?? [];
        $msgids = [$field['label'] ?? null, $field['description'] ?? null];
        foreach ($msgids as $msgid) {
            // The length floor is load-bearing: a degenerate short msgid would
            // make every strpos() below vacuously true.
            TinyAssert::true(
                is_string($msgid) && strlen($msgid) > 20,
                'skip_confirm_auth must carry both a label and a description to translate'
            );
        }

        // A msgid absent from the template is untranslatable for whoever
        // maintains the catalogues next, and nothing else would report it.
        $pot = file_get_contents($languages . 'twoinc-payment-gateway.pot');
        foreach ($msgids as $msgid) {
            TinyAssert::true(
                strpos($pot, $msgid) !== false,
                'the .pot is missing a skip_confirm_auth msgid — regenerate it'
            );
        }
        // One recognisable fragment per locale is enough: the msgid assertion
        // below is what pins the lookup, and a fragment survives any later
        // rewording of the rest of the sentence.
        $fragments = [
            'nl_NL' => ['zonder geldig WordPress-beveiligingstoken', 'het aanvullende WordPress-beveiligingstoken'],
            'nb_NO' => ['uten gyldig WordPress-sikkerhetstoken', 'bare over det ekstra sikkerhetstokenet fra WordPress'],
            'sv_SE' => ['utan giltig WordPress-säkerhetstoken', 'bara över den extra säkerhetstoken från WordPress'],
        ];

        foreach ($fragments as $locale => $expected) {
            $mo = file_get_contents($languages . 'twoinc-payment-gateway-' . $locale . '.mo');
            foreach ($msgids as $msgid) {
                // A msgid that has drifted from the source literal misses the
                // lookup and renders English however good the msgstr is. __()
                // is stubbed to identity here, so nothing else can see that.
                TinyAssert::true(
                    strpos($mo, $msgid) !== false,
                    "compiled $locale msgid has drifted from the source literal "
                        . '(recompile with msgfmt after editing the .po?)'
                );
            }
            foreach ($expected as $fragment) {
                TinyAssert::true(
                    strpos($mo, $fragment) !== false,
                    "compiled $locale catalogue is missing the skip_confirm_auth copy — "
                        . 'that shop would render English'
                );
            }
        }
    }

    private static function testPaymentTermsTypeOfferedOnlyToShopsAlreadyOnEndOfMonth(): void
    {
        $gateway = self::gateway();
        $key = $gateway->get_option_key();

        foreach (
            [
                [null, false, 'no settings row at all (fresh install)'],
                [['payment_terms_type' => ''], false, 'stored empty'],
                [['payment_terms_type' => 'standard'], false, 'stored standard'],
                [['payment_terms_type' => 'end_of_month'], true, 'stored end_of_month'],
            ] as $case
        ) {
            [$stored, $expected, $description] = $case;
            if (is_null($stored)) {
                unset($GLOBALS['__twoinc_test_options'][$key]);
            } else {
                $GLOBALS['__twoinc_test_options'][$key] = $stored;
            }
            $gateway->init_form_fields();
            TinyAssert::same(
                $expected,
                array_key_exists('payment_terms_type', $gateway->form_fields),
                "payment_terms_type visibility, $description"
            );
        }

        $GLOBALS['__twoinc_test_options'][$key] = ['payment_terms_type' => 'end_of_month'];
        $gateway->init_form_fields();
        TinyAssert::same(
            ['standard', 'end_of_month'],
            array_keys($gateway->form_fields['payment_terms_type']['options']),
            'the shown field still offers both terms types'
        );

        // WC_Settings_API::process_admin_options() only writes keys present in get_form_fields().
        $GLOBALS['__twoinc_test_options'][$key] = ['payment_terms_type' => 'standard'];
        $gateway->init_form_fields();
        $gateway->process_admin_options();
        TinyAssert::same('standard', $GLOBALS['__twoinc_test_options'][$key]['payment_terms_type']);

        unset($GLOBALS['__twoinc_test_options'][$key]);
    }

    private static function testSoleTraderHasNoMerchantToggleSetting(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }
        };
        $gateway->init_form_fields();
        // Nothing merchant-facing left to configure (TWO-25163) — neither the
        // toggle nor the section heading that existed only to carry it.
        TinyAssert::same(false, array_key_exists('enable_sole_trader', $gateway->form_fields));
        TinyAssert::same(false, array_key_exists('section_sole_trader', $gateway->form_fields));

        // An upgraded install that stored the toggle has the dead key removed
        // from the settings blob rather than left behind.
        $key = $gateway->get_option_key();
        $drop = new ReflectionMethod(WC_Twoinc::class, 'drop_removed_settings');
        $drop->setAccessible(true);

        $GLOBALS['__twoinc_test_options'][$key] = ['enable_sole_trader' => 'no', 'api_key' => 'keep-me'];
        $gateway->init_settings();
        $drop->invoke($gateway);
        TinyAssert::same(['api_key' => 'keep-me'], $GLOBALS['__twoinc_test_options'][$key]);

        // Nothing stored: the routine self-limits and leaves the blob alone.
        $GLOBALS['__twoinc_test_options'][$key] = ['api_key' => 'keep-me'];
        $gateway->init_settings();
        $drop->invoke($gateway);
        TinyAssert::same(['api_key' => 'keep-me'], $GLOBALS['__twoinc_test_options'][$key]);
    }

    private static function testSoleTraderHiddenWhenRegistryOmitsIt(): void
    {
        // Countries without sole trader support return an empty list:
        // registered businesses need no registry enrollment, so the
        // endpoint deliberately omits them.
        $gateway = self::soleTraderGateway([], [
            '/registry/v1/supported-company-types/' => self::registryOk([]),
        ]);
        TinyAssert::same(false, WC_Twoinc_Sole_Trader::is_available($gateway, 'NO'));
    }

    private static function testSoleTraderRegistryErrorFallsBackToNoSoleTrader(): void
    {
        // Network error
        $gateway = self::soleTraderGateway([], []);
        TinyAssert::same([], WC_Twoinc_Sole_Trader::get_supported_company_types($gateway, 'GB'));

        // Non-200
        WC_Twoinc_Sole_Trader::reset_cache();
        $gateway = self::soleTraderGateway([], [
            '/registry/v1/supported-company-types/' => ['response' => ['code' => 404], 'body' => ''],
        ]);
        TinyAssert::same([], WC_Twoinc_Sole_Trader::get_supported_company_types($gateway, 'GB'));

        // Malformed body
        WC_Twoinc_Sole_Trader::reset_cache();
        $gateway = self::soleTraderGateway([], [
            '/registry/v1/supported-company-types/' => ['response' => ['code' => 200], 'body' => 'not json'],
        ]);
        TinyAssert::same([], WC_Twoinc_Sole_Trader::get_supported_company_types($gateway, 'GB'));
    }

    private static function testSoleTraderRegistryRejectsMalformedCountry(): void
    {
        $gateway = self::soleTraderGateway([], [
            '/registry/v1/supported-company-types/' => self::registryOk(['SOLE_TRADER']),
        ]);
        // Never hits the API for junk country input
        TinyAssert::same([], WC_Twoinc_Sole_Trader::get_supported_company_types($gateway, ''));
        TinyAssert::same([], WC_Twoinc_Sole_Trader::get_supported_company_types($gateway, 'G'));
        TinyAssert::same([], WC_Twoinc_Sole_Trader::get_supported_company_types($gateway, 'GBR'));
        TinyAssert::same([], $gateway->requests);
    }

    private static function testSoleTraderRegistryResponseCachedPerRequest(): void
    {
        $gateway = self::soleTraderGateway([], [
            '/registry/v1/supported-company-types/' => self::registryOk(['SOLE_TRADER']),
        ]);
        WC_Twoinc_Sole_Trader::get_supported_company_types($gateway, 'GB');
        WC_Twoinc_Sole_Trader::get_supported_company_types($gateway, 'GB');
        WC_Twoinc_Sole_Trader::get_supported_company_types($gateway, 'gb');
        TinyAssert::same(1, count($gateway->requests));
        // A different country is its own cache entry
        WC_Twoinc_Sole_Trader::get_supported_company_types($gateway, 'US');
        TinyAssert::same(2, count($gateway->requests));
    }

    /**
     * TWO-26173: the availability check fires with update_order_review on a country change, so it must not write
     * the session, whose whole contents (the customer address loaded before the change included) it would write back.
     */
    private static function testSoleTraderTypesCachedOutsideTheSession(): void
    {
        $key = WC_Twoinc_Sole_Trader::CACHE_KEY_PREFIX . 'FR';
        $fresh = ['types' => ['SOLE_TRADER'], 'fetched_at' => time()];
        $expired = ['types' => [], 'fetched_at' => time() - WC_Twoinc_Sole_Trader::CACHE_TTL_SECONDS];
        // [registry response, transient before, requests, available, transient after, description]
        $cases = [
            [self::registryOk(['SOLE_TRADER']), null, 1, true, ['SOLE_TRADER'], 'cold cache fetches and stores per country'],
            [self::registryOk([]), $fresh, 0, true, ['SOLE_TRADER'], 'fresh entry from an earlier request is used'],
            [self::registryOk(['SOLE_TRADER']), $expired, 1, true, ['SOLE_TRADER'], 'expired entry is refetched'],
            [['response' => ['code' => 503], 'body' => ''], null, 1, false, null, 'registry error is not stored'],
        ];
        foreach ($cases as [$response, $before, $requests, $available, $after, $desc]) {
            WC_Twoinc_Sole_Trader::reset_cache();
            $GLOBALS['__twoinc_test_transients'] = null === $before ? [] : [$key => $before];
            WC()->session = new StubSession();
            $gateway = self::soleTraderGateway([], ['/registry/v1/supported-company-types/' => $response]);
            TinyAssert::same($available, WC_Twoinc_Sole_Trader::is_available($gateway, 'fr'), "$desc: available");
            TinyAssert::same($requests, count($gateway->requests), "$desc: requests");
            TinyAssert::same($after, $GLOBALS['__twoinc_test_transients'][$key]['types'] ?? null, "$desc: stored");
            TinyAssert::same(null, WC()->session->get($key), "$desc: session untouched");
        }
    }

    private static function testSoleTraderTokenMintReadsHeaderCaseInsensitively(): void
    {
        WC()->session = new StubSession();
        $gateway = self::soleTraderGateway([], [
            '/registry/v1/delegation' => [
                'response' => ['code' => 200],
                'headers' => ['Two-Delegated-Authority-Token' => 'reg-token'],
            ],
            '/autofill/v1/delegation' => [
                'response' => ['code' => 200],
                'headers' => ['two-delegated-authority-token' => 'autofill-token'],
            ],
        ]);
        TinyAssert::same(
            ['delegation_token' => 'reg-token', 'autofill_token' => 'autofill-token'],
            WC_Twoinc_Sole_Trader::mint_tokens($gateway)
        );
    }

    private static function testSoleTraderTokenMintFailsClosed(): void
    {
        WC()->session = new StubSession();
        // Second mint failing voids the pair — never hand the browser half a flow
        $gateway = self::soleTraderGateway([], [
            '/registry/v1/delegation' => [
                'response' => ['code' => 200],
                'headers' => ['two-delegated-authority-token' => 'reg-token'],
            ],
            '/autofill/v1/delegation' => ['response' => ['code' => 500], 'headers' => []],
        ]);
        TinyAssert::same(null, WC_Twoinc_Sole_Trader::mint_tokens($gateway));

        // Missing header on a 200 also fails closed
        $gateway = self::soleTraderGateway([], [
            '/registry/v1/delegation' => ['response' => ['code' => 200], 'headers' => []],
            '/autofill/v1/delegation' => [
                'response' => ['code' => 200],
                'headers' => ['two-delegated-authority-token' => 'autofill-token'],
            ],
        ]);
        TinyAssert::same(null, WC_Twoinc_Sole_Trader::mint_tokens($gateway));
    }

    private static function testSoleTraderSignupUrlFollowsEnvAndFilter(): void
    {
        $gateway = self::soleTraderGateway(['checkout_env' => 'production'], []);
        TinyAssert::same('https://checkout.two.inc/soletrader/signup', WC_Twoinc_Sole_Trader::get_signup_page_url($gateway));

        $gateway = self::soleTraderGateway(['checkout_env' => 'SANDBOX'], []);
        TinyAssert::same('https://checkout.sandbox.two.inc/soletrader/signup', WC_Twoinc_Sole_Trader::get_signup_page_url($gateway));

        // Brand overlays adjust via the filter
        add_filter('twoinc_sole_trader_signup_url', function ($url) {
            return $url . '?brand=acme';
        });
        TinyAssert::same('https://checkout.sandbox.two.inc/soletrader/signup?brand=acme', WC_Twoinc_Sole_Trader::get_signup_page_url($gateway));
    }

    private static function testEnvironmentModeNormalisesStoredCheckoutEnv(): void
    {
        $cases = [
            ['', 'sandbox'],
            ['PROD', 'production'],
            ['Production', 'production'],
            ['SANDBOX', 'sandbox'],
            ['staging', 'staging'],
            // Outside the allowlist -> sandbox, never production (TWO-26604).
            // The mode splices into the API hostname, so hostile admin input
            // must not steer it off-domain.
            ['evil.example/', 'sandbox'],
            ['api.evil.example/#', 'sandbox'],
            ['foo', 'sandbox'],
        ];
        foreach ($cases as [$stored, $expected]) {
            $gateway = self::soleTraderGateway(['checkout_env' => $stored], []);
            TinyAssert::same($expected, WC_Twoinc_Helper::get_environment_mode($gateway), $stored ?: '(empty)');
        }
    }

    private static function testLocaleFollowsRequestLocaleWithEnglishFallback(): void
    {
        // The locale travels as the Accept-Language header and the invoice
        // PDF `lang` param, so it must describe the language of the request
        // being served. determine_locale() is the source (the stub is the
        // only definition in the harness — reverting to get_user_locale()
        // would fatal here), and an empty result falls back to en_US rather
        // than sending a blank header.
        $GLOBALS['__twoinc_test_locale'] = 'nb_NO';
        try {
            TinyAssert::same('nb_NO', WC_Twoinc_Helper::get_locale());
            $GLOBALS['__twoinc_test_locale'] = '';
            TinyAssert::same('en_US', WC_Twoinc_Helper::get_locale());
        } finally {
            unset($GLOBALS['__twoinc_test_locale']);
        }
    }

    private static function testEnvironmentHostFollowsModeAndBrandTemplate(): void
    {
        // Two brand (default): production drops the mode suffix.
        $gateway = self::soleTraderGateway(['checkout_env' => 'production'], []);
        TinyAssert::same('https://api.two.inc', WC_Twoinc_Helper::get_environment_host('api', $gateway));

        $gateway = self::soleTraderGateway(['checkout_env' => 'SANDBOX'], []);
        TinyAssert::same('https://api.sandbox.two.inc', WC_Twoinc_Helper::get_environment_host('api', $gateway));

        $gateway = self::soleTraderGateway(['checkout_env' => 'staging'], []);
        TinyAssert::same('https://api.staging.two.inc', WC_Twoinc_Helper::get_environment_host('api', $gateway));
        TinyAssert::same('https://checkout.staging.two.inc', WC_Twoinc_Helper::get_environment_host('checkout', $gateway));

        // A brand overlay's template carries the brand's own domain.
        WC_Twoinc_Brand::reset();
        self::useTestbrand();
        TinyAssert::same(
            'https://api.staging.testbrand.example',
            WC_Twoinc_Helper::get_environment_host('api', $gateway)
        );
    }

    private static function testCheckoutHostFollowsStoredModeNotHostname(): void
    {
        $make = static function (array $options) {
            return new class ($options) extends WC_Twoinc {
                private $options;
                public function __construct($options)
                {
                    $this->id = WC_Twoinc_Brand::get('gateway_id');
                    $this->options = $options;
                }
                public function get_option($key, $empty_value = null)
                {
                    return $this->options[$key] ?? $empty_value ?? '';
                }
            };
        };

        // Hostname plays no part (TWO-26604): a stored production reaches
        // production on a merchant domain and on a *.staging.two.inc one.
        $GLOBALS['test_home_url'] = 'https://shop.merchant.example';
        TinyAssert::same('https://api.two.inc', $make(['checkout_env' => 'production'])->get_twoinc_checkout_host());
        $GLOBALS['test_home_url'] = 'https://woocom.staging.two.inc';
        TinyAssert::same('https://api.two.inc', $make(['checkout_env' => 'production'])->get_twoinc_checkout_host());

        // The stored mode decides, on any hostname.
        TinyAssert::same(
            'https://api.staging.two.inc',
            $make(['checkout_env' => 'staging'])->get_twoinc_checkout_host()
        );
        $GLOBALS['test_home_url'] = 'https://brand-shop.staging.brand.example';
        TinyAssert::same('https://api.staging.two.inc', $make(['checkout_env' => 'staging'])->get_twoinc_checkout_host());
    }

    /**
     * The invariant TWO-25170 violated: every service host the gateway emits
     * resolves to the environment the API host resolves to, so a hosted
     * signup page never rejects a delegation token minted in another
     * environment.
     */
    private static function testServiceHostsShareTheApiHostsEnvironment(): void
    {
        $make = static function (array $options) {
            return new class ($options) extends WC_Twoinc {
                private $options;
                public function __construct($options)
                {
                    $this->id = WC_Twoinc_Brand::get('gateway_id');
                    $this->options = $options;
                }
                public function get_option($key, $empty_value = null)
                {
                    return $this->options[$key] ?? $empty_value ?? '';
                }
            };
        };

        // A stored staging puts every service host on staging, on any
        // hostname (TWO-26604: no hostname detection).
        $GLOBALS['test_home_url'] = 'https://woocom.staging.two.inc';
        $gateway = $make(['checkout_env' => 'staging']);
        TinyAssert::same('https://api.staging.two.inc', $gateway->get_twoinc_checkout_host());
        TinyAssert::same(
            'https://checkout.staging.two.inc',
            WC_Twoinc_Helper::get_environment_host('checkout', $gateway)
        );
        TinyAssert::same(
            'https://checkout.staging.two.inc/soletrader/signup',
            WC_Twoinc_Sole_Trader::get_signup_page_url($gateway)
        );
        TinyAssert::same('https://checkout.staging.two.inc/terms', $gateway->get_terms_page_url());

        // A stored sandbox follows sandbox.
        $gateway = $make(['checkout_env' => 'sandbox']);
        TinyAssert::same('https://api.sandbox.two.inc', $gateway->get_twoinc_checkout_host());
        TinyAssert::same(
            'https://checkout.sandbox.two.inc',
            WC_Twoinc_Helper::get_environment_host('checkout', $gateway)
        );

        // A production merchant shop: production API, production page.
        $GLOBALS['test_home_url'] = 'https://shop.merchant.example';
        $gateway = $make(['checkout_env' => 'production']);
        TinyAssert::same('https://api.two.inc', $gateway->get_twoinc_checkout_host());
        TinyAssert::same(
            'https://checkout.two.inc',
            WC_Twoinc_Helper::get_environment_host('checkout', $gateway)
        );
        TinyAssert::same('https://checkout.two.inc/terms', $gateway->get_terms_page_url());

        // Brand-agnostic: an overlay's own domains follow the same rule, with
        // no brand-specific branch; the resolution is template-driven.
        WC_Twoinc_Brand::reset();
        self::useTestbrand();
        $gateway = $make(['checkout_env' => 'staging']);
        TinyAssert::same('https://api.staging.testbrand.example', $gateway->get_twoinc_checkout_host());
        TinyAssert::same(
            'https://checkout.staging.testbrand.example',
            WC_Twoinc_Helper::get_environment_host('checkout', $gateway)
        );
    }

    /**
     * TWO-40. An internally-minted `TWO:`-prefixed identifier travels the
     * same single write/pairing/validation/submission path as any registry
     * number — the ONE special case is display.
     *
     * The unavoidable platform wrinkle the guide warns about is a native
     * "identification number"-style field with its own format validation, on
     * which a colon-bearing value simply fails to save. WooCommerce has none:
     * the org number rides a plugin-registered plain text field with no
     * `validate` and no `type` coercion, and the prefix must never be stripped
     * to make some field accept it. Asserted rather than assumed, because
     * adding a `validate` here later would break sole-trader checkout silently
     * and nowhere near this line.
     */
    private static function testCompanyIdFieldHasNoFormatValidationToTripOverAPrefixedNumber(): void
    {
        $gateway = new class extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_option($key, $empty_value = null)
            {
                return '';
            }
        };

        $field = (new WC_Twoinc_Checkout($gateway))->update_company_fields(['billing' => []])['billing']['company_id'];

        TinyAssert::true(
            !array_key_exists('validate', $field),
            'company_id must carry no format validation — a TWO: value has to save verbatim'
        );
        TinyAssert::true(
            !array_key_exists('maxlength', $field) && !array_key_exists('custom_attributes', $field),
            'company_id must carry no length cap or input attributes to truncate a minted identifier'
        );
        TinyAssert::same(false, $field['required']);
    }

    /**
     * TWO-40. The organisation number is captured once, at checkout, on
     * the invoice-role address, and stored on the order — and no later
     * edit-time path can overwrite it with an empty value, because no
     * edit-time path sends it at all.
     *
     * This is the WooCommerce audit the porting guide asks for. On the
     * platform this ports from, the admin-edit and tracking-number-update
     * paths DID send the buyer company, and both could send it empty once the
     * checkout session that resolved it was gone. Here the edit body carries
     * the addresses and the line items and no buyer company at all, so there
     * is nothing for a session-less request to blank. Pinned as a test rather
     * than left as a reading of the code, because "the edit body grew a buyer
     * block" is exactly the change that would reintroduce it silently.
     */
    private static function testOrderEditNeverCarriesTheOrganisationNumber(): void
    {
        $create = self::composeOrder();
        // Given: creation is where the number is carried
        TinyAssert::same('912345678', $create['buyer']['company']['organization_number']);

        // When: the same order is composed for an edit PUT
        $edit = WC_Twoinc_Helper::compose_twoinc_edit_order(new StubOrder(), 'IT', 'Project X', '');

        // Then: no buyer block at all, so no organisation number to blank
        TinyAssert::same(false, array_key_exists('buyer', $edit));
        TinyAssert::same(
            false,
            strpos(json_encode($edit), 'organization_number') !== false
        );
    }

    /**
     * TWO-40, TWO-27109. Three service hosts, three INDEPENDENT developer
     * overrides under the names the other Two plugins use, honoured only
     * where WordPress says the site is a developer's.
     *
     * The checkout-page override matters on its own rather than riding on the
     * API one: that host is loaded by the BUYER'S BROWSER (sole-trader signup,
     * company search), so a value the shop's own server process can reach is
     * not necessarily one the browser can.
     */
    private static function testDevHostOverridesAreIndependentAndProductionSafe(): void
    {
        $make = static function (string $mode) {
            return new class ($mode) extends WC_Twoinc {
                private $mode;
                public function __construct($mode)
                {
                    $this->id = WC_Twoinc_Brand::get('gateway_id');
                    $this->mode = $mode;
                }
                public function get_option($key, $empty_value = null)
                {
                    return $key === 'checkout_env' ? $this->mode : ($empty_value ?? '');
                }
            };
        };
        $vars = ['TWO_API_BASE_URL', 'TWO_CHECKOUT_BASE_URL', 'TWO_PORTAL_BASE_URL', 'TWOINC_DEV_API_HOST', 'TWOINC_DEV_CHECKOUT_HOST', 'TWOINC_DEV_PORTAL_HOST'];
        $prod = ['https://api.two.inc', 'https://checkout.two.inc', 'https://portal.two.inc/auth/merchant/signup'];

        // [WordPress environment type, stored mode, variables set, API host, checkout host, signup URL, why]
        $cases = [
            ['local', 'production', ['TWO_API_BASE_URL' => 'http://portal.localhost/api'],
                'http://portal.localhost/api', 'https://checkout.staging.two.inc', 'https://portal.two.inc/auth/merchant/signup',
                'only the API host moves; the others follow its environment or fall back on their own'],
            ['development', 'production', ['TWO_API_BASE_URL' => 'http://portal.localhost/api', 'TWO_CHECKOUT_BASE_URL' => 'https://checkout.tunnel.example'],
                'http://portal.localhost/api', 'https://checkout.tunnel.example', 'https://portal.two.inc/auth/merchant/signup',
                'the checkout page moves on its own variable'],
            ['local', 'production', ['TWO_PORTAL_BASE_URL' => 'http://portal.localhost/'],
                'https://api.two.inc', 'https://checkout.two.inc', 'http://portal.localhost/auth/merchant/signup',
                'the portal override replaces the origin and keeps the brand\'s signup path'],
            ['local', 'sandbox', ['TWO_API_BASE_URL' => 'https://api.staging.two.inc'],
                'https://api.staging.two.inc', 'https://checkout.staging.two.inc', 'https://portal.two.inc/auth/merchant/signup',
                'on a developer\'s site the override applies whatever environment is stored, as on Magento'],
            ['local', 'production', ['TWOINC_DEV_API_HOST' => 'http://legacy.localhost/api'],
                'http://legacy.localhost/api', 'https://checkout.staging.two.inc', 'https://portal.two.inc/auth/merchant/signup',
                'the old name is still read for one release'],
            ['local', 'production', ['TWOINC_DEV_API_HOST' => 'http://legacy.localhost/api', 'TWO_API_BASE_URL' => 'http://portal.localhost/api'],
                'http://portal.localhost/api', 'https://checkout.staging.two.inc', 'https://portal.two.inc/auth/merchant/signup',
                'the shared name wins over the old one'],
            ['production', 'production', array_fill_keys($vars, 'http://leaked.example'),
                $prod[0], $prod[1], $prod[2], 'a production site honours none, even when every variable leaks in'],
            ['staging', 'production', array_fill_keys($vars, 'http://leaked.example'),
                $prod[0], $prod[1], $prod[2], 'a staging site is not a developer\'s site'],
        ];
        foreach ($cases as [$type, $mode, $set, $api, $checkout, $signup, $description]) {
            $GLOBALS['__twoinc_test_wp_environment_type'] = $type;
            $GLOBALS['__twoinc_test_logs'] = [];
            foreach ($vars as $var) {
                putenv(isset($set[$var]) ? "$var={$set[$var]}" : $var);
            }
            $gateway = $make($mode);
            TinyAssert::same(
                [$api, $checkout, $signup],
                [$gateway->get_twoinc_checkout_host(), WC_Twoinc_Helper::get_environment_host('checkout', $gateway), WC_Twoinc_Helper::get_merchant_portal_signup_url($gateway)],
                $description
            );
        }

        // The old name says what replaces it, once per request.
        $GLOBALS['__twoinc_test_wp_environment_type'] = 'local';
        foreach ($vars as $var) {
            putenv($var);
        }
        putenv('TWOINC_DEV_CHECKOUT_HOST=https://checkout.legacy.example');
        $GLOBALS['__twoinc_test_logs'] = [];
        WC_Twoinc_Helper::get_dev_host_override('checkout', $make('production'));
        WC_Twoinc_Helper::get_dev_host_override('checkout', $make('production'));
        $logged = array_values(array_filter(array_column($GLOBALS['__twoinc_test_logs'], 'message'), static function ($m) {
            return strpos($m, 'TWOINC_DEV_CHECKOUT_HOST is deprecated') !== false && strpos($m, 'set TWO_CHECKOUT_BASE_URL instead') !== false;
        }));
        TinyAssert::same(1, count($logged), 'the deprecation is logged once, naming the replacement');
        putenv('TWOINC_DEV_CHECKOUT_HOST');

        // An unknown service name never resolves to an override.
        TinyAssert::same('', WC_Twoinc_Helper::get_dev_host_override('nonexistent', $make('production')));
        unset($GLOBALS['__twoinc_test_wp_environment_type']);
    }

    /**
     * TWO-25386: stub gateway for the fulfilment-trigger, SSL-verify and
     * subtitle tests below — same shape as the checkout-host stubs above,
     * plus recording on_order_completed calls so the dispatch tests can
     * assert without touching a real WC order.
     */
    private static function fulfilmentTriggerGateway(array $options)
    {
        return new class ($options) extends WC_Twoinc {
            private $options;
            public $completedCalls = [];
            public $cancelledCalls = [];
            public function __construct($options)
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
                $this->options = $options;
            }
            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }
            public function on_order_completed($order_id)
            {
                $this->completedCalls[] = $order_id;
                return true;
            }
            public function on_order_cancelled($order_id)
            {
                $this->cancelledCalls[] = $order_id;
                return true;
            }
        };
    }

    private static function testFulfilmentTriggerStatusesDefaultToCompleted(): void
    {
        $gateway = self::fulfilmentTriggerGateway([]);
        TinyAssert::same(['completed'], $gateway->get_fulfilment_trigger_statuses());
    }

    private static function testFulfilmentTriggerStatusesNormalizeWcPrefix(): void
    {
        $gateway = self::fulfilmentTriggerGateway(['fulfilment_trigger_statuses' => ['wc-on-hold', 'processing']]);
        TinyAssert::same(['on-hold', 'processing'], $gateway->get_fulfilment_trigger_statuses());
    }

    /**
     * The real bug TWO-25386 closes: WooCommerce used to fire fulfilment
     * only on the hardcoded 'completed' hook, silently desyncing any
     * merchant whose workflow never reaches that status (e.g. a
     * custom-order-status plugin). A merchant-configured non-'completed'
     * status must now dispatch fulfilment through the one status-change
     * dispatcher (TWO-26291).
     */
    private static function testFulfilmentTriggerStatusHonoursMerchantConfiguredNonCompletedStatus(): void
    {
        $gateway = self::fulfilmentTriggerGateway(self::CONFIGURED + ['fulfilment_trigger_statuses' => ['processing']]);

        self::withGatewayInstance($gateway, function () {
            WC_Twoinc::on_order_status_changed(501, 'pending', 'processing');
        });

        TinyAssert::same(
            [501],
            $gateway->completedCalls,
            'a merchant-configured non-completed status must trigger fulfilment'
        );
    }

    /**
     * The flip side: once a merchant has narrowed the trigger set, a status
     * NOT in that set — including the old hardcoded 'completed' — must not
     * fire fulfilment. Otherwise the setting is decorative.
     */
    private static function testFulfilmentTriggerStatusDoesNotFireForUnconfiguredStatus(): void
    {
        $gateway = self::fulfilmentTriggerGateway(self::CONFIGURED + ['fulfilment_trigger_statuses' => ['processing']]);

        self::withGatewayInstance($gateway, function () {
            WC_Twoinc::on_order_status_changed(502, 'processing', 'completed');
        });

        TinyAssert::same(
            [],
            $gateway->completedCalls,
            'completed must not fire fulfilment when it is not the configured trigger status'
        );
    }

    /**
     * TWO-25386: 'cancelled' and 'refunded' have their own dedicated
     * dispatch with different Two API semantics — they must never be
     * selectable as a fulfilment trigger, or a merchant could configure
     * "Cancelled" and have Two told a cancelled order was fulfilled.
     */
    private static function testFulfilmentTriggerExcludesCancelledAndRefundedFromOptionsAndStoredValue(): void
    {
        $gateway = self::fulfilmentTriggerGateway([]);
        $method = new ReflectionMethod(WC_Twoinc::class, 'get_order_status_options');
        $method->setAccessible(true);
        $options = $method->invoke($gateway);
        TinyAssert::true(!array_key_exists('cancelled', $options), 'cancelled must not be a selectable trigger status');
        TinyAssert::true(!array_key_exists('refunded', $options), 'refunded must not be a selectable trigger status');

        // Defensively stripped from the stored value too, in case a stale
        // or hand-edited settings row contains one.
        $gateway = self::fulfilmentTriggerGateway(['fulfilment_trigger_statuses' => ['cancelled', 'processing']]);
        TinyAssert::same(['processing'], $gateway->get_fulfilment_trigger_statuses());

        // If every configured status is excluded, fall back to 'completed'
        // rather than leaving fulfilment un-triggerable.
        $gateway = self::fulfilmentTriggerGateway(['fulfilment_trigger_statuses' => ['cancelled', 'refunded']]);
        TinyAssert::same(['completed'], $gateway->get_fulfilment_trigger_statuses());
    }

    /**
     * The actual safety net, independent of the multiselect's own options
     * list: on_order_status_changed() checks cancelled/refunded FIRST and
     * unconditionally, ahead of the merchant-configured trigger set, so a
     * cancellation can never be mis-dispatched as a fulfilment even against
     * a stale settings row.
     */
    private static function testCancelledOrderNeverMisdispatchesAsFulfilmentEvenIfConfiguredAsTrigger(): void
    {
        $gateway = self::fulfilmentTriggerGateway(self::CONFIGURED + ['fulfilment_trigger_statuses' => ['cancelled']]);

        self::withGatewayInstance($gateway, function () {
            WC_Twoinc::on_order_status_changed(503, 'processing', 'cancelled');
        });

        TinyAssert::same([503], $gateway->cancelledCalls, 'cancelled must still dispatch on_order_cancelled');
        TinyAssert::same([], $gateway->completedCalls, 'cancelled must never dispatch on_order_completed');
    }

    /** A gateway with an API key and merchant id, so status changes are sent. */
    private const CONFIGURED = ['api_key' => 'key', 'merchant_id' => 'merchant'];

    /**
     * TWO-26291: one status change sends one request. Fires the hooks
     * WooCommerce 9.9 core fires, in its order, on each path that changes a
     * status, against the dispatch hooks the plugin file registers. Before,
     * the constructor's per-status hooks and the woocommerce_order_edit_status
     * fallback both ran on a manual change, so Two got the fulfilment or
     * cancellation twice (three times from an action button).
     */
    private static function testStatusChangeIsSentToTwoOnceOnEveryWooCommercePath(): void
    {
        TinyAssert::same(
            0,
            preg_match("/add_action\([^;]*'on_order_(completed|cancelled|refunded)'/", file_get_contents(__DIR__ . '/../../class/WC_Twoinc.php')),
            'the gateway constructor binds no status hook of its own'
        );

        preg_match_all(
            "/add_action\('(woocommerce_[a-z_]+)', 'WC_Twoinc::(on_order_[a-z_]+)', \d+, (\d+)\)/",
            file_get_contents(__DIR__ . '/../../tillit-payment-gateway.php'),
            $registrations,
            PREG_SET_ORDER
        );
        $edit = static function ($id, $to) {
            return ['woocommerce_order_edit_status', $id, $to];
        };
        $saved = static function ($id, $from, $to) {
            return [
                ['woocommerce_order_status_' . $to, $id],
                ['woocommerce_order_status_' . $from . '_to_' . $to, $id],
                ['woocommerce_order_status_changed', $id, $from, $to],
            ];
        };
        // [hooks fired, each [hook, ...args], expected fulfilments, expected cancellations, description]
        $paths = [
            [array_merge([$edit(701, 'completed')], $saved(701, 'processing', 'completed')), [701], [], 'order screen save'],
            [array_merge([$edit(702, 'completed')], $saved(702, 'processing', 'completed'), [$edit(702, 'completed')]), [702], [], 'action button or bulk action'],
            [array_merge([$edit(703, 'cancelled')], $saved(703, 'processing', 'cancelled')), [], [703], 'order screen cancel'],
            [array_merge($saved(704, 'pending', 'cancelled'), [['woocommerce_cancelled_order', 704]]), [], [704], 'customer cancel link'],
            [$saved(705, 'processing', 'completed'), [705], [], 'REST or code'],
        ];
        $saved_filters = $GLOBALS['__twoinc_test_filters'] ?? [];
        try {
            foreach ($paths as [$fired, $expected_fulfilments, $expected_cancellations, $description]) {
                $GLOBALS['__twoinc_test_filters'] = [];
                foreach ($registrations as [, $hook, $method, $accepted_args]) {
                    add_action($hook, 'WC_Twoinc::' . $method, 10, (int) $accepted_args);
                }
                $gateway = self::fulfilmentTriggerGateway(self::CONFIGURED);
                self::withGatewayInstance($gateway, function () use ($fired) {
                    foreach ($fired as $call) {
                        do_action(...$call);
                    }
                });
                TinyAssert::same($expected_fulfilments, $gateway->completedCalls, $description . ': fulfilments sent');
                TinyAssert::same($expected_cancellations, $gateway->cancelledCalls, $description . ': cancellations sent');
            }
        } finally {
            $GLOBALS['__twoinc_test_filters'] = $saved_filters;
        }
    }

    /** As when the constructor bound the status hooks only once an API key and merchant id were set. */
    private static function testStatusChangeSendsNothingForAnUnconfiguredGateway(): void
    {
        $cases = [
            [[], 'no API key or merchant id'],
            [['api_key' => 'key'], 'no merchant id'],
            [['merchant_id' => 'merchant'], 'no API key'],
        ];
        foreach ($cases as [$options, $description]) {
            $gateway = self::fulfilmentTriggerGateway($options);
            self::withGatewayInstance($gateway, function () {
                WC_Twoinc::on_order_status_changed(801, 'processing', 'completed');
                WC_Twoinc::on_order_status_changed(802, 'processing', 'cancelled');
            });
            TinyAssert::same([], array_merge($gateway->completedCalls, $gateway->cancelledCalls), $description);
        }
    }

    /**
     * TWO-26291: the legacy list's bulk handler used to fulfil or cancel each
     * order itself, on top of WooCommerce's own status change. It now reports
     * what that status change returned and sends nothing.
     */
    private static function testLegacyBulkActionReportsTheStatusChangeWithoutSendingAgain(): void
    {
        $gateway = new class (self::CONFIGURED) extends WC_Twoinc {
            private $options;
            public $completedCalls = [];
            public function __construct($options)
            {
                $this->options = $options;
            }
            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }
            public function on_order_completed($order_id)
            {
                $this->completedCalls[] = $order_id;
                return [901 => true, 902 => false][$order_id] ?? null;
            }
        };
        $redirect = self::withGatewayInstance($gateway, function () {
            foreach ([901, 902, 903] as $order_id) {
                WC_Twoinc::on_order_status_changed($order_id, 'processing', 'completed');
            }
            return WC_Twoinc::on_order_bulk_edit_action('edit.php', 'mark_completed', ['901', '902', '903', '904']);
        });
        TinyAssert::same([901, 902, 903], $gateway->completedCalls, 'one send per status change, none from the bulk handler');
        TinyAssert::same(
            'edit.php?' . http_build_query(['bulk_action' => 'marked_completed', 'two_success' => '901', 'two_failure' => '902']),
            $redirect,
            'success and failure are the status change results'
        );
        TinyAssert::same('edit.php', WC_Twoinc::on_order_bulk_edit_action('edit.php', 'trash', ['901']), 'other bulk actions pass through');
        TinyAssert::true(
            strpos(
                file_get_contents(__DIR__ . '/../../tillit-payment-gateway.php'),
                "add_filter('handle_bulk_actions-edit-shop_order', 'WC_Twoinc::on_order_bulk_edit_action', 20, 3);"
            ) !== false,
            'registered after the WooCommerce handler (priority 10)'
        );
    }

    /**
     * The toggle alone decides the outcome — no environment carve-out.
     * Merchants behind a corporate TLS-terminating proxy need the bypass
     * in production too.
     */
    private static function testShouldDisableSslVerifyFollowsToggleInEveryEnvironment(): void
    {
        $cases = [
            ['no', 'PROD', false, 'toggle off must never bypass, even in production'],
            ['no', 'staging', false, 'toggle off must never bypass, even outside production'],
            ['yes', 'PROD', true, 'toggle on must bypass in production'],
            ['yes', 'staging', true, 'toggle on must bypass outside production'],
        ];
        foreach ($cases as [$toggle, $env, $expected, $message]) {
            $gateway = self::fulfilmentTriggerGateway(['disable_ssl_verify' => $toggle, 'checkout_env' => $env]);
            $method = new ReflectionMethod(WC_Twoinc::class, 'should_disable_ssl_verify');
            $method->setAccessible(true);
            TinyAssert::same($expected, $method->invoke($gateway), $message);
        }
    }

    private static function testPaymentSubtitlePrefersMerchantFreeTextOverBrandTagline(): void
    {
        self::useTaglineBrand();
        $gateway = self::fulfilmentTriggerGateway(['payment_subtitle' => 'Buy now, pay in 30 days']);
        TinyAssert::same(
            '<div class="twoinc-payment-subtitle">Buy now, pay in 30 days</div>',
            $gateway->get_pay_subtitle()
        );
    }

    /**
     * The element is decided on the escaped value, so copy that is only markup
     * the escaper drops falls through to the brand tagline rather than emitting
     * an empty styled div.
     */
    private static function testPaymentSubtitleOfOnlyDroppedMarkupEmitsNoElement(): void
    {
        // [merchant subtitle, why].
        $cases = [
            ['<img src=x>', 'a tag the escaper drops leaves nothing to show'],
            ['<b></b>', 'nor does an empty inline element'],
            ['   ', 'nor does whitespace'],
            ['<b> </b>', 'nor does markup whose only content is whitespace, which survives escaping'],
        ];

        foreach ($cases as [$configured, $description]) {
            self::reset();
            self::useTaglineBrand();
            $gateway = self::fulfilmentTriggerGateway(['payment_subtitle' => $configured]);
            TinyAssert::same(
                '<div class="twoinc-payment-subtitle">For all companies, '
                . '<a href="https://taglinebrand.example/faq" target="_blank" rel="noopener">'
                . 'read more</a>.</div>',
                $gateway->get_pay_subtitle(),
                $description
            );
        }
    }

    private static function testPaymentSubtitleFallsBackToBrandTaglineWhenBlank(): void
    {
        self::useTaglineBrand();
        $gateway = self::fulfilmentTriggerGateway([]);
        TinyAssert::same(
            '<div class="twoinc-payment-subtitle">For all companies, '
                . '<a href="https://taglinebrand.example/faq" target="_blank" rel="noopener">'
                . 'read more</a>.</div>',
            $gateway->get_pay_subtitle()
        );
    }

    /**
     * The tagline sentence comes from the runtime gettext catalogue, which a
     * shop owner can edit with a string-translation plugin, so it is escaped
     * on the same terms as merchant free text and an all-markup translation
     * emits no element at all.
     */
    private static function testBrandTaglineIsEscapedAndAnEmptyResultEmitsNoElement(): void
    {
        $tagline = '<div class="twoinc-payment-subtitle">For all companies, '
            . '<a href="https://taglinebrand.example/faq" target="_blank" rel="noopener">'
            . 'read more</a>.</div>';

        // [translation standing in for the tagline msgid, expected subtitle, why].
        $cases = [
            [
                'For all companies, %1$sread more%2$s.<img src=x onerror=alert(1)>',
                $tagline,
                'markup appended to the translation never reaches the page',
            ],
            ['<img src=x>', '', 'a translation the escaper empties emits no element'],
        ];

        foreach ($cases as [$translation, $expected, $description]) {
            self::reset();
            self::useTaglineBrand();
            $GLOBALS['__twoinc_test_translations'] = [
                'For all companies, %1$sread more%2$s.' => $translation,
            ];
            TinyAssert::same($expected, self::fulfilmentTriggerGateway([])->get_pay_subtitle(), $description);
        }

        self::reset();
    }

    /**
     * TWO-25502: the merchant setting is the only source of truth. A Swedish
     * base country no longer forces it on at read time — the one-time
     * backfill below is what keeps Swedish shops sending subtotals.
     */
    private static function testTaxSubtotalsRequiredWhenMerchantOptsIn(): void
    {
        $prop = new ReflectionProperty(WC_Twoinc::class, 'instance');
        $prop->setAccessible(true);

        foreach ([['NO', 'no', false], ['NO', 'yes', true], ['SE', 'no', false], ['SE', 'yes', true]] as $case) {
            list($country, $stored, $expected) = $case;
            $GLOBALS['__twoinc_test_base_country'] = $country;
            $prop->setValue(null, self::fulfilmentTriggerGateway(['enable_tax_subtotals' => $stored]));
            TinyAssert::same(
                $expected,
                WC_Twoinc_Helper::is_tax_subtotals_required_by_twoinc(),
                "base country $country with stored '$stored'"
            );
        }

        $prop->setValue(null, null);
    }

    /**
     * TWO-26340: a refund sends tax_subtotals exactly when "Validate tax subtotals" is on, as order create and
     * update do: its lines summed per rate, leaving out a rate that refunds nothing.
     */
    private static function testRefundTaxSubtotalsFollowTheValidateTaxSubtotalsSetting(): void
    {
        $prop = new ReflectionProperty(WC_Twoinc::class, 'instance');
        $prop->setAccessible(true);
        $line = static function (float $net, float $tax, int $rate_id, array $meta = []) {
            return new StubProductLineItem(['line_total' => $net, 'line_subtotal' => $net, 'line_tax' => $tax, 'taxes' => [$rate_id => $tax], 'meta' => $meta]);
        };
        // A quantity-only refund line has no tax of its own: it takes its rate from the order line it refunds, item 7.
        $parent = new StubTaxOrder(self::stubTaxRows([[1, 25.0, false], [2, 12.0, false]]), [], [], 1, [7 => $line(10.0, 1.2, 2)]);
        $at25 = ['tax_amount' => '-25.00', 'tax_rate' => '0.250000', 'taxable_amount' => '-100.00'];
        $at12 = ['tax_amount' => '-1.20', 'tax_rate' => '0.120000', 'taxable_amount' => '-10.00'];
        $zeroAt12 = ['tax_amount' => '0.00', 'tax_rate' => '0.120000', 'taxable_amount' => '0.00'];
        // [stored setting, refunded lines, expected tax_subtotals (null: not sent), description]
        $cases = [
            ['yes', [$line(-100.0, -25.0, 1)], [$at25], 'on: one rate'],
            ['yes', [$line(-100.0, -25.0, 1), $line(-10.0, -1.2, 2)], [$at25, $at12], 'on: one subtotal per rate'],
            ['yes', [$line(-100.0, -25.0, 1), $line(0.0, 0.0, 2, ['_refunded_item_id' => 7])], [$at25, $zeroAt12], 'on: a rate whose lines refund nothing (quantity only) keeps a zero subtotal'],
            ['no', [$line(-100.0, -25.0, 1)], null, 'off: not sent'],
        ];
        foreach ($cases as [$stored, $lines, $expected, $description]) {
            $prop->setValue(null, self::fulfilmentTriggerGateway(['enable_tax_subtotals' => $stored]));
            $gross = 0.0;
            foreach ($lines as $item) {
                $gross += $item['line_total'] + $item['line_tax'];
            }
            $body = WC_Twoinc_Helper::compose_twoinc_refund(new StubRefund(['line_item' => $lines], []), abs($gross), $parent);
            TinyAssert::same($expected, $body['tax_subtotals'] ?? null, $description);
            TinyAssert::same($body, WC_Twoinc_Helper::recompute_totals_from_lines($body, $body), "$description: recomputing from the lines changes nothing");
        }
        $prop->setValue(null, null);
    }

    private static function testTaxSubtotalsSettingIsOnByDefaultForNewInstalls(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }
        };
        $gateway->init_form_fields();
        $field = $gateway->form_fields['enable_tax_subtotals'];

        TinyAssert::same('Validate tax subtotals', $field['title']);
        TinyAssert::same('yes', $field['default']);
        TinyAssert::true(
            strpos($field['description'], 'Sweden') === false,
            "description must not claim Sweden is unconditional, got: {$field['description']}"
        );
    }

    /**
     * TWO-26340: the fee apply_cart_fee() adds is marked on its order item at checkout and sent as BUYER_FEE, and so is
     * a refund of it. Any other fee, and a fee placed before the marker existed, is still sent as SERVICE.
     */
    private static function testOnlyThePaymentTermsFeeIsSentAsBuyerFee(): void
    {
        $label = self::runApplyCartFee([])->fees[0]['name'];
        $item = static function () {
            return new class () {
                public $meta = [];

                public function add_meta_data($key, $value, $unique = false)
                {
                    $this->meta[$key] = $value;
                }
            };
        };
        $ours = $item();
        WC_Twoinc_Payment_Terms::mark_buyer_fee_item($ours, sanitize_title($label), (object) ['id' => sanitize_title($label), 'name' => $label]);
        $theirs = $item();
        WC_Twoinc_Payment_Terms::mark_buyer_fee_item($theirs, 'handling', (object) ['id' => 'handling', 'name' => 'Handling']);
        TinyAssert::same(1, count($ours->meta), 'the payment terms fee item is marked');
        TinyAssert::same([], $theirs->meta, 'a third-party fee item is not marked');

        // A fee by the same label added first takes the id, so WooCommerce refuses this one: the one by that id is not ours.
        $cart = new StubFeeCart();
        $cart->add_fee($label, 3.0);
        self::runApplyCartFee([], $cart);
        $first = $item();
        WC_Twoinc_Payment_Terms::mark_buyer_fee_item($first, sanitize_title($label), (object) ['id' => sanitize_title($label), 'name' => $label]);
        TinyAssert::same([], $first->meta, 'a fee that took the label first is not marked');

        $order = new StubTaxOrder(self::stubTaxRows([[1, 25.0, false]]), [], [], 1, [5 => new StubShippingItem(10.0, 2.5, [1 => 2.5], $ours->meta)]);
        $fee = static function (array $meta, float $sign = 1.0) {
            return new StubShippingItem($sign * 10.0, $sign * 2.5, [1 => $sign * 2.5], $meta);
        };
        // [fee line, refund?, expected type, description]
        $cases = [
            [$fee($ours->meta), false, 'BUYER_FEE', 'the payment terms fee'],
            [$fee($theirs->meta), false, 'SERVICE', 'a third-party fee'],
            [$fee([]), false, 'SERVICE', 'a fee placed before the marker existed'],
            [$fee(['_refunded_item_id' => 5], -1.0), true, 'BUYER_FEE', 'a refund of the payment terms fee'],
        ];
        foreach ($cases as [$line, $refund, $expected, $description]) {
            $items = WC_Twoinc_Helper::get_line_items([], [], [$line], $order, $refund, $order);
            TinyAssert::same($expected, $items[0]['type'], $description);
        }

        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/tillit-payment-gateway.php');
        TinyAssert::true(
            strpos($source, "add_action('woocommerce_checkout_create_order_fee_item', ['WC_Twoinc_Payment_Terms', 'mark_buyer_fee_item'], 10, 3);") !== false,
            'the fee item marker is registered, with the fee among its arguments'
        );
    }

    /**
     * TWO-26340: the control is PrestaShop's: the same label, help text and default, under a "Tax" heading that
     * follows an "Order management" one.
     */
    private static function testTaxSubtotalsSettingMatchesTheOtherPlugins(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }
        };
        $gateway->init_form_fields();
        $headings = [];
        foreach ($gateway->form_fields as $name => $field) {
            if ($name === 'enable_tax_subtotals') {
                break;
            }
            if (($field['type'] ?? '') === 'title') {
                $headings[] = $field['title'];
            }
        }
        $field = $gateway->form_fields['enable_tax_subtotals'];

        TinyAssert::same(['Order management', 'Tax'], array_slice($headings, -2), 'the headings above the control');
        TinyAssert::same('Validate tax subtotals', $field['title'], 'label');
        TinyAssert::same('yes', $field['default'], 'default');
        TinyAssert::same(
            'When checked, a per-tax-rate tax_subtotals breakdown is sent with orders, order updates and refunds, for validation against the order lines. When unchecked, tax_subtotals is omitted from all of them.',
            $field['description'],
            'help text'
        );
    }

    /**
     * Gateway whose settings blob comes from the seeded wp option, so
     * update_option() writes back through the same row the migration reads.
     */
    private static function taxSubtotalsGateway(): WC_Twoinc
    {
        return new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
                $this->init_settings();
            }
        };
    }

    private static function seedTaxSubtotalsSettings(?string $stored): string
    {
        $key = 'woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings';
        // A brand-new install has no row at all; WC_Settings_API then serves
        // the field default rather than anything the migration could read.
        $GLOBALS['__twoinc_test_options'][$key] = $stored === null ? [] : ['enable_tax_subtotals' => $stored];
        return $key;
    }

    /**
     * The legacy row goes once, and the record's freshness stamp
     * stays, because the admin's terms-state notice reads that.
     */
    private static function testFabricatedDueInDaysRowIsDroppedOnce(): void
    {
        $due = WC_Twoinc_Brand::prefixed_name('merchant_due_in_days');
        $stamp = WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on');
        $method = new ReflectionMethod(WC_Twoinc::class, 'drop_fabricated_due_in_days');
        $method->setAccessible(true);

        $GLOBALS['__twoinc_test_options'][$due] = 14;
        $GLOBALS['__twoinc_test_options'][$stamp] = time();

        $method->invoke(self::gateway());
        TinyAssert::same(false, array_key_exists($due, $GLOBALS['__twoinc_test_options']), 'the legacy row is dropped');
        TinyAssert::true(array_key_exists($stamp, $GLOBALS['__twoinc_test_options']), 'the freshness stamp stays');

        // A value stored after the drop is the merchant's own and survives.
        $GLOBALS['__twoinc_test_options'][$due] = 21;
        $method->invoke(self::gateway());
        TinyAssert::same(21, $GLOBALS['__twoinc_test_options'][$due], 'a later value is not dropped again');
    }

    private static function runTaxSubtotalsBackfill(WC_Twoinc $gateway): void
    {
        $method = new ReflectionMethod(WC_Twoinc::class, 'migrate_se_tax_subtotals');
        $method->setAccessible(true);
        $method->invoke($gateway);
    }

    /**
     * TWO-25502: the backfill opts a Swedish install in exactly once, and
     * touches nothing else. Each case runs twice to prove the marker holds.
     */
    private static function testSeTaxSubtotalsBackfill(): void
    {
        $cases = [
            ['SE', 'no', 'yes', 'Swedish install that stored no is opted in'],
            ['SE', 'yes', 'yes', 'Swedish install already on is left alone'],
            ['NO', 'no', 'no', 'non-Swedish install is never touched'],
            ['SE', null, null, 'install with no stored key keeps the field default'],
        ];
        foreach ($cases as $case) {
            list($country, $stored, $expected, $description) = $case;
            $GLOBALS['__twoinc_test_base_country'] = $country;
            $key = self::seedTaxSubtotalsSettings($stored);
            delete_option(WC_Twoinc_Brand::prefixed_name('tax_subtotals_se_backfilled'));

            self::runTaxSubtotalsBackfill(self::taxSubtotalsGateway());
            self::runTaxSubtotalsBackfill(self::taxSubtotalsGateway());

            $actual = $GLOBALS['__twoinc_test_options'][$key]['enable_tax_subtotals'] ?? null;
            TinyAssert::same($expected, $actual, $description);
        }
    }

    private static function testSeTaxSubtotalsBackfillDoesNotUndoAMerchantOptOut(): void
    {
        $GLOBALS['__twoinc_test_base_country'] = 'SE';
        $key = self::seedTaxSubtotalsSettings('no');

        self::runTaxSubtotalsBackfill(self::taxSubtotalsGateway());
        TinyAssert::same('yes', $GLOBALS['__twoinc_test_options'][$key]['enable_tax_subtotals']);

        $GLOBALS['__twoinc_test_options'][$key]['enable_tax_subtotals'] = 'no';
        self::runTaxSubtotalsBackfill(self::taxSubtotalsGateway());
        TinyAssert::same('no', $GLOBALS['__twoinc_test_options'][$key]['enable_tax_subtotals']);
    }

    private static function testCheckoutEnvOptionsPreserveStoredModeWithoutSettingsApi(): void
    {
        // The options builder must read the raw settings row, never
        // WC_Settings_API::get_option — that path re-enters
        // init_form_fields() on installs missing the key (fresh installs)
        // and recurses. The stub gateway would mask that, so assert the
        // read goes through the wp option instead.
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }
            public function get_option($key, $empty_value = null)
            {
                throw new RuntimeException('settings API consulted from options builder');
            }
        };
        $key = $gateway->get_option_key();

        // Fresh install: no settings row at all.
        TinyAssert::same(['production', 'sandbox'], array_keys($gateway->get_checkout_env_options()));

        // A stored staging is preserved as an option.
        $GLOBALS['__twoinc_test_options'][$key] = ['checkout_env' => 'staging'];
        TinyAssert::same(['production', 'sandbox', 'staging'], array_keys($gateway->get_checkout_env_options()));

        // Garbage is NOT perpetuated as a selectable option.
        $GLOBALS['__twoinc_test_options'][$key] = ['checkout_env' => 'evil.example/'];
        TinyAssert::same(['production', 'sandbox'], array_keys($gateway->get_checkout_env_options()));
    }

    // ── Invoice download state check (TWO-25041) ────────────────────

    /**
     * Gateway fake for the invoice-download flow: make_request pops queued
     * responses per endpoint prefix (so the retry can see a different
     * response than the first fetch) and logs every call with its params
     * and timeout.
     */
    private static function invoiceGateway(array $responses): WC_Twoinc
    {
        return new class ($responses) extends WC_Twoinc {
            private $responses;
            public $requests = [];

            public function __construct($responses)
            {
                $this->responses = $responses;
            }

            public function get_option($key, $empty_value = null)
            {
                return $empty_value ?? '';
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                $this->requests[] = ['endpoint' => $endpoint, 'params' => $params, 'timeout' => $timeout];
                foreach ($this->responses as $prefix => &$queue) {
                    if (strpos($endpoint, $prefix) === 0) {
                        return count($queue) > 1 ? array_shift($queue) : $queue[0];
                    }
                }
                return new WP_Error();
            }
        };
    }

    private static function invoiceOrder(): StubOrder
    {
        $order = new StubOrder();
        $order->meta[WC_Twoinc_Brand::prefixed_name('order_id')] = 'two-order-id';
        return $order;
    }

    private static function pdfOk(): array
    {
        return ['response' => ['code' => 200], 'body' => '%PDF-1.4 test'];
    }

    private static function notFulfilled(): array
    {
        return ['response' => ['code' => 400], 'body' => json_encode(['error_code' => 'ORDER_NOT_FULFILLED'])];
    }

    private static function orderState(string $state): array
    {
        return ['response' => ['code' => 200], 'body' => json_encode(['state' => $state])];
    }

    private static function invoiceCallCount($gateway): int
    {
        return count(array_filter($gateway->requests, static function ($r) {
            return strpos($r['endpoint'], '/v1/invoice/') === 0;
        }));
    }

    private static function testInvoiceDownloadStreamsPdf(): void
    {
        $gateway = self::invoiceGateway(['/v1/invoice/' => [self::pdfOk()]]);
        $result = $gateway->resolve_invoice_download(self::invoiceOrder(), 'original');
        TinyAssert::same('stream', $result['action']);
        TinyAssert::same('%PDF-1.4 test', $result['body']);
        // Straight-through success: one invoice fetch, no order-state fetch.
        TinyAssert::same(1, count($gateway->requests));
        TinyAssert::same('original', $gateway->requests[0]['params']['v']);
        // A blocking browser navigation chaining up to three serial calls:
        // must run on a tighter timeout than make_request's default 30s.
        TinyAssert::true($gateway->requests[0]['timeout'] < 30);
    }

    private static function testInvoiceDownloadFulfillingIsInfoNotice(): void
    {
        $gateway = self::invoiceGateway([
            '/v1/invoice/' => [self::notFulfilled()],
            '/v1/order/' => [self::orderState('FULFILLING')],
        ]);
        $result = $gateway->resolve_invoice_download(self::invoiceOrder(), 'original');
        TinyAssert::same('notice', $result['action']);
        TinyAssert::same('info', $result['level']);
        TinyAssert::true(strpos($result['message'], 'still being prepared') !== false);
        // No pointless retry while the order is still FULFILLING.
        TinyAssert::same(1, self::invoiceCallCount($gateway));
    }

    private static function testInvoiceDownloadFulfilledRetriesOnceThenStreams(): void
    {
        $gateway = self::invoiceGateway([
            '/v1/invoice/' => [self::notFulfilled(), self::pdfOk()],
            '/v1/order/' => [self::orderState('FULFILLED')],
        ]);
        $result = $gateway->resolve_invoice_download(self::invoiceOrder(), 'original');
        TinyAssert::same('stream', $result['action']);
        TinyAssert::same(2, self::invoiceCallCount($gateway));
    }

    private static function testInvoiceDownloadFulfilledRetryFailureIsError(): void
    {
        $gateway = self::invoiceGateway([
            '/v1/invoice/' => [self::notFulfilled(), self::notFulfilled()],
            '/v1/order/' => [self::orderState('FULFILLED')],
        ]);
        $result = $gateway->resolve_invoice_download(self::invoiceOrder(), 'original');
        TinyAssert::same('notice', $result['action']);
        TinyAssert::same('error', $result['level']);
        // The terminal message surfaces the API error_code, not only the
        // bare HTTP code (get_twoinc_error_msg's generic 400 string).
        TinyAssert::true(strpos($result['message'], 'ORDER_NOT_FULFILLED') !== false);
        // Retried exactly once.
        TinyAssert::same(2, self::invoiceCallCount($gateway));
    }

    private static function testInvoiceDownloadOtherStateNamesState(): void
    {
        $gateway = self::invoiceGateway([
            '/v1/invoice/' => [self::notFulfilled()],
            '/v1/order/' => [self::orderState('CANCELLED')],
        ]);
        $result = $gateway->resolve_invoice_download(self::invoiceOrder(), 'original');
        TinyAssert::same('notice', $result['action']);
        TinyAssert::same('info', $result['level']);
        TinyAssert::true(strpos($result['message'], 'CANCELLED') !== false);
        TinyAssert::same(1, self::invoiceCallCount($gateway));
    }

    private static function testInvoiceDownloadOtherErrorKeepsTodayBehaviour(): void
    {
        $gateway = self::invoiceGateway([
            '/v1/invoice/' => [['response' => ['code' => 403], 'body' => json_encode(['error_code' => 'FORBIDDEN'])]],
        ]);
        $result = $gateway->resolve_invoice_download(self::invoiceOrder(), 'original');
        TinyAssert::same('notice', $result['action']);
        TinyAssert::same('error', $result['level']);
        TinyAssert::true(strpos($result['message'], 'FORBIDDEN') !== false);
        // Errors other than ORDER_NOT_FULFILLED never trigger the
        // order-state fetch: today's terminal path, unchanged.
        TinyAssert::same(1, count($gateway->requests));
    }

    private static function testInvoiceDownloadMissingOrderIdIsError(): void
    {
        $gateway = self::invoiceGateway([]);
        $result = $gateway->resolve_invoice_download(new StubOrder(), 'original');
        TinyAssert::same('notice', $result['action']);
        TinyAssert::same('error', $result['level']);
        // Never call the API with an empty order id.
        TinyAssert::same(0, count($gateway->requests));
    }

    private static function testInvoiceDownload200NonPdfIsError(): void
    {
        $gateway = self::invoiceGateway([
            '/v1/invoice/' => [['response' => ['code' => 200], 'body' => json_encode(['unexpected' => 'json'])]],
        ]);
        $result = $gateway->resolve_invoice_download(self::invoiceOrder(), 'original');
        // A 200 that is not a PDF must not be streamed as a .pdf.
        TinyAssert::same('notice', $result['action']);
        TinyAssert::same('error', $result['level']);
    }

    private static function testInvoiceDownloadCreditNoteOmitsVOriginal(): void
    {
        $gateway = self::invoiceGateway(['/v1/invoice/' => [self::pdfOk()]]);
        $result = $gateway->resolve_invoice_download(self::invoiceOrder(), 'credit_note');
        TinyAssert::same('stream', $result['action']);
        TinyAssert::same(false, array_key_exists('v', $gateway->requests[0]['params']));
        TinyAssert::true(strpos($result['filename'], 'credit-note') !== false);
    }

    /**
     * A StubOrder that is a Two order (payment method matches the brand
     * gateway id) with a Two order-id meta, registered as wc_get_order(42).
     */
    private static function registerTwoOrder(): StubOrder
    {
        $order = self::invoiceOrder();
        $order->payment_method = WC_Twoinc_Brand::get('gateway_id');
        $GLOBALS['__twoinc_test_wc_orders'] = [42 => $order];
        return $order;
    }

    private static function runDownloadHandler(): string
    {
        try {
            WC_Twoinc::ajax_download_invoice();
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }
        return '';
    }

    private static function withGatewayInstance(WC_Twoinc $gateway, callable $fn)
    {
        $prop = new ReflectionProperty(WC_Twoinc::class, 'instance');
        $prop->setAccessible(true);
        $prop->setValue(null, $gateway);
        try {
            return $fn();
        } finally {
            $prop->setValue(null, null);
        }
    }

    private static function testInvoiceDownloadCapabilityGate(): void
    {
        $_GET['_wpnonce'] = 'test';
        $_GET['order_id'] = '42';
        $_GET['variant'] = 'original';

        // The order lookup runs before the capability gate: an unknown
        // order 404s regardless of capabilities.
        $GLOBALS['__twoinc_test_caps'] = [];
        $GLOBALS['__twoinc_test_object_caps'] = [];
        $GLOBALS['__twoinc_test_wc_orders'] = [];
        TinyAssert::true(strpos(self::runDownloadHandler(), 'Order not found') !== false);

        // The gate is the per-order meta capability: holding the blanket
        // edit_shop_orders type capability but NOT edit_shop_order on this
        // specific order (multi-vendor / restricted-visibility plugins hook
        // the meta-cap) must be denied.
        self::registerTwoOrder();
        $GLOBALS['__twoinc_test_caps'] = ['edit_shop_orders'];
        $GLOBALS['__twoinc_test_object_caps'] = ['edit_shop_order:41'];
        $message = self::runDownloadHandler();
        TinyAssert::true(strpos($message, 'not allowed') !== false, 'expected wp_die without per-order edit_shop_order');

        // With the per-order grant the gate passes: the handler proceeds to
        // the API call (WP_Error here → error notice) and redirects back to
        // the order edit screen with the notice parked in a transient.
        $GLOBALS['__twoinc_test_object_caps'] = ['edit_shop_order:42'];
        $GLOBALS['__twoinc_test_transients'] = [];
        $message = self::withGatewayInstance(self::invoiceGateway([]), function () {
            return self::runDownloadHandler();
        });
        TinyAssert::true(strpos($message, 'redirect:') === 0, 'per-order grant must pass the gate and redirect');
        TinyAssert::true(isset($GLOBALS['__twoinc_test_transients']['twoinc_invoice_notice_1_42']), 'notice transient must be keyed by user AND order');

        unset($_GET['_wpnonce'], $_GET['order_id'], $_GET['variant']);
        unset($GLOBALS['__twoinc_test_caps'], $GLOBALS['__twoinc_test_object_caps'], $GLOBALS['__twoinc_test_wc_orders'], $GLOBALS['__twoinc_test_transients']);
    }

    private static function testInvoiceDownloadTokenScopedToOrderAndVariant(): void
    {
        // Mint side: the order-screen download button.
        $order = self::registerTwoOrder();
        $GLOBALS['__twoinc_test_token_url_actions'] = [];
        ob_start();
        self::invoiceGateway([])->add_invoice_credit_note_urls($order);
        ob_end_clean();
        TinyAssert::same(['twoinc_download_invoice_42_original'], $GLOBALS['__twoinc_test_token_url_actions']);

        // Verify side: the ajax handler checks the SAME order+variant-scoped
        // action — not the shared twoinc_admin_csrf_token the XHR handlers use.
        $_GET['_wpnonce'] = 'test';
        $_GET['order_id'] = '42';
        $_GET['variant'] = 'original';
        $GLOBALS['__twoinc_test_caps'] = [];
        $GLOBALS['__twoinc_test_object_caps'] = [];
        $GLOBALS['__twoinc_test_referer_actions'] = [];
        self::runDownloadHandler();
        TinyAssert::same(['twoinc_download_invoice_42_original'], $GLOBALS['__twoinc_test_referer_actions']);

        unset($_GET['_wpnonce'], $_GET['order_id'], $_GET['variant']);
        unset($GLOBALS['__twoinc_test_caps'], $GLOBALS['__twoinc_test_object_caps'], $GLOBALS['__twoinc_test_wc_orders']);
        unset($GLOBALS['__twoinc_test_token_url_actions'], $GLOBALS['__twoinc_test_referer_actions']);
    }

    /**
     * TWO-27373: the order screen offers the invoice whenever Two holds one, wherever the fulfilment came from, and
     * not before. A recorded fulfilled state or an invoice number answers without a call; any other recorded state
     * may be stale, so Two's state decides; only when Two cannot be read does the WooCommerce status decide.
     */
    private static function testTheInvoiceLinkWaitsForTwosFulfilment(): void
    {
        $cases = [
            // recorded state, Two's state (null: read fails), WooCommerce status, invoice number, link shown, Two asked, description
            ['FULFILLING', null, 'completed', '', true, false, 'the plugin\'s own fulfilment, recorded'],
            ['FULFILLED', null, 'processing', '', true, false, 'a recorded fulfilled order moved back to processing'],
            ['DELIVERED', null, 'completed', '', true, false, 'a recorded delivered order'],
            ['PARTIALLY_REFUNDED', null, 'completed', '', true, false, 'a recorded partly refunded order'],
            ['REFUNDED', null, 'refunded', '', true, false, 'a recorded refunded order'],
            ['VERIFIED', null, 'completed', 'INV-1001', true, false, 'a legacy order holding an invoice number'],
            ['CONFIRMED', 'FULFILLED', 'completed', '', true, true, 'fulfilled in the merchant portal or API, completed here'],
            ['CONFIRMED', 'FULFILLED', 'processing', '', true, true, 'fulfilled in the merchant portal or API, still processing here'],
            ['VERIFIED', 'FULFILLING', 'completed', '', true, true, 'the plugin\'s fulfil refused as Two had already fulfilled: stale state'],
            ['', 'FULFILLED', 'processing', '', true, true, 'no recorded state, fulfilled at Two'],
            ['UNVERIFIED', 'UNVERIFIED', 'completed', '', false, true, 'completed here, Two has not verified'],
            ['VERIFIED', 'VERIFIED', 'completed', '', false, true, 'completed here, Two has not fulfilled'],
            ['CONFIRMED', 'CONFIRMED', 'completed', '', false, true, 'completed here, Two refused the fulfilment'],
            ['CONFIRMED', 'CONFIRMED', 'processing', '', false, true, 'before fulfilment'],
            ['CANCELLED', 'CANCELLED', 'completed', '', false, false, 'a recorded cancelled order: terminal, Two not asked'],
            ['CANCELLED', null, 'completed', '', false, false, 'a recorded cancelled order while Two is unreachable: no wait, no link'],
            ['', 'CONFIRMED', 'completed', '', false, true, 'no recorded state, completed here, not fulfilled at Two'],
            ['CONFIRMED', null, 'completed', '', true, true, 'Two unreadable: the completed status decides'],
            ['CONFIRMED', null, 'processing', '', false, true, 'Two unreadable: the processing status decides'],
        ];
        foreach ($cases as [$recorded, $live, $status, $invoice_number, $shown, $asked, $description]) {
            $order = self::registerTwoOrder();
            $order->status = $status;
            if ('' !== $recorded) {
                $order->meta[WC_Twoinc_Brand::meta_key('order_state')] = $recorded;
            }
            if ('' !== $invoice_number) {
                $order->meta['invoice_number'] = $invoice_number;
            }
            $gateway = self::invoiceGateway(null === $live ? [] : ['/v1/order/' => [self::orderState($live)]]);
            ob_start();
            $gateway->add_invoice_credit_note_urls($order);
            $html = ob_get_clean();
            TinyAssert::same(
                ['shown' => $shown, 'asked' => $asked],
                ['shown' => strpos($html, 'Download Two invoice') !== false, 'asked' => [] !== $gateway->requests],
                $description
            );
        }
        unset($GLOBALS['__twoinc_test_wc_orders']);
    }

    private static function testInvoiceDownloadNoticeIsolatedPerOrder(): void
    {
        // The renderer must be STATIC: it is registered on admin_notices in
        // load_twoinc_classes() (plugins_loaded), not the gateway
        // constructor — on the order edit screen the gateway is only
        // constructed during the metabox render, AFTER admin_notices has
        // fired, so a constructor registration silently never renders the
        // notice (the TWO-25041 "button does nothing" bug).
        TinyAssert::true(
            (new ReflectionMethod(WC_Twoinc::class, 'render_invoice_download_notice'))->isStatic(),
            'render_invoice_download_notice must be static so plugins_loaded can register it without a gateway instance'
        );

        $GLOBALS['__twoinc_test_transients'] = [
            'twoinc_invoice_notice_1_42' => ['level' => 'info', 'message' => 'notice for order 42'],
            'twoinc_invoice_notice_1_43' => ['level' => 'error', 'message' => 'notice for order 43'],
        ];

        $render = static function () {
            ob_start();
            WC_Twoinc::render_invoice_download_notice();
            return ob_get_clean();
        };

        // No resolvable order id on the current screen: render nothing,
        // consume nothing (no leaking onto unrelated wp-admin pages).
        TinyAssert::same('', $render());
        TinyAssert::same(2, count($GLOBALS['__twoinc_test_transients']));

        // HPOS order edit screen for order 42: only order 42's notice
        // renders and only its transient is consumed.
        $_GET['page'] = 'wc-orders';
        $_GET['id'] = '42';
        $out = $render();
        TinyAssert::true(strpos($out, 'notice for order 42') !== false);
        TinyAssert::true(strpos($out, 'notice for order 43') === false, 'order B notice must not leak to order A screen');
        TinyAssert::true(!isset($GLOBALS['__twoinc_test_transients']['twoinc_invoice_notice_1_42']));
        TinyAssert::true(isset($GLOBALS['__twoinc_test_transients']['twoinc_invoice_notice_1_43']));
        unset($_GET['page'], $_GET['id']);

        // Legacy (post.php?post=N) order edit screen for order 43.
        $_GET['post'] = '43';
        $out = $render();
        TinyAssert::true(strpos($out, 'notice for order 43') !== false);
        TinyAssert::same(0, count($GLOBALS['__twoinc_test_transients']));
        unset($_GET['post']);

        unset($GLOBALS['__twoinc_test_transients']);
    }

    private static function testInvoiceStreamFilenameSanitizesOrderId(): void
    {
        $gateway = self::invoiceGateway(['/v1/invoice/' => [self::pdfOk()]]);
        $order = new StubOrder();
        $order->meta[WC_Twoinc_Brand::prefixed_name('order_id')] = 'ab"c;d e/f.pdf';
        $result = $gateway->resolve_invoice_download($order, 'original');
        TinyAssert::same('stream', $result['action']);
        // Raw meta lands in a quoted Content-Disposition filename: anything
        // outside [A-Za-z0-9_-] must be stripped.
        TinyAssert::true(strpos($result['filename'], 'abcdefpdf.pdf') !== false);
        TinyAssert::same(false, strpbrk($result['filename'], '";/ ') !== false, 'filename must not carry quote/semicolon/slash/space');
    }

    // ── Negative-discount guard (TWO-25097) ─────────────────────────

    private static function testNegativeDiscountGuardPassesLegitimateDiscount(): void
    {
        // (a) A legitimate positive discount passes through untouched.
        $line_item = new StubProductLineItem([
            'name' => 'Discounted widget',
            'line_subtotal' => 100.0,
            'line_total' => 90.0,
            'line_tax' => 22.5,
            'quantity' => 2,
        ]);

        $items = WC_Twoinc_Helper::get_line_items([$line_item], [], [], new StubOrder());

        TinyAssert::same(1, count($items));
        TinyAssert::same('10.00', $items[0]['discount_amount']);
        TinyAssert::same('90.00', $items[0]['net_amount']);
    }

    private static function testNegativeDiscountGuardThrowsOnNegativeLineDiscount(): void
    {
        // (b) A genuinely negative line discount fails loud with a clear
        // message — never silently clamped to zero.
        $line_item = new StubProductLineItem([
            'name' => 'Broken widget',
            'line_subtotal' => 90.0,
            'line_total' => 100.0,
        ]);

        $thrown = null;
        try {
            WC_Twoinc_Helper::get_line_items([$line_item], [], [], new StubOrder());
        } catch (Exception $e) {
            $thrown = $e;
        }

        TinyAssert::true($thrown instanceof Exception, 'negative line discount must throw');
        TinyAssert::true(
            strpos($thrown->getMessage(), 'Negative discount amount calculated') !== false,
            'exception must name the negative-discount failure'
        );
        TinyAssert::true(
            strpos($thrown->getMessage(), 'Broken widget') !== false,
            'exception must identify the offending product'
        );
    }

    private static function testOrderDiscountIsFlooredAtZeroAndNeverRefused(): void
    {
        // TWO-26285: the order-level discount_amount is informational. It is
        // get_total_discount() rounded once and floored at 0, on both compose
        // bodies, and never refuses the order. A negative total is a markup,
        // so it is not reported as a discount.
        $cases = [
            [0.0, '0.00', 'no discount'],
            [12.5, '12.50', 'a positive discount, untouched'],
            [-5.0, '0.00', 'a negative total (a markup), floored at zero, not refused'],
            [-0.002, '0.00', 'negative sub-cent residue, plain zero'],
            [0.004, '0.00', 'positive sub-cent residue, plain zero'],
            [0.005, '0.01', 'half a cent rounds up before the floor'],
        ];
        foreach ($cases as [$native, $expected, $description]) {
            $order = new class ($native) extends StubOrder {
                private $total_discount;
                public function __construct($total_discount)
                {
                    $this->total_discount = $total_discount;
                }
                public function get_total_discount()
                {
                    return $this->total_discount;
                }
            };
            $create = WC_Twoinc_Helper::compose_twoinc_order($order, 'test-order-reference', '912345678', 'IT', 'Project X', '', []);
            TinyAssert::same($expected, $create['discount_amount'], 'create: ' . $description);
            $edit = WC_Twoinc_Helper::compose_twoinc_edit_order($order, 'IT', 'Project X', '');
            TinyAssert::same($expected, $edit['discount_amount'], 'edit: ' . $description);
        }
    }

    private static function testNegativeDiscountGuardNoFalsePositiveFromEarlyRounding(): void
    {
        // (c) Rounding-order regression (the PrestaShop TWO-24741 finding): a
        // native-precision difference that only goes negative if the operands
        // are rounded early must NOT false-positive.
        //
        // 25.024 - 25.026 = -0.002 at native precision, which rounds to
        // zero at the payload boundary. Rounding the operands first gives
        // 25.02 - 25.03 = -0.01, a phantom negative that would fire the
        // fail-loud throw on a legitimate cart.
        $line_item = new StubProductLineItem([
            'name' => 'Residue widget',
            'line_subtotal' => 25.024,
            'line_total' => 25.026,
        ]);

        $items = WC_Twoinc_Helper::get_line_items([$line_item], [], [], new StubOrder());

        TinyAssert::same(1, count($items));
        // Once-rounded sub-cent residue is zero — and plain '0.00', never
        // a negative-zero '-0.00' artefact in the payload.
        TinyAssert::same('0.00', $items[0]['discount_amount']);
    }

    private static function testNegativeDiscountGuardSkipsRefundLineItems(): void
    {
        // Refund bodies carry NEGATED line amounts: refunding a discounted
        // line gives e.g. -100 - (-90) = -10, a legitimately negative
        // discount diff. The guard must not fire there — refund behaviour
        // is unchanged (compose_twoinc_refund passes is_refund = true).
        $line_item = new StubProductLineItem([
            'name' => 'Refunded widget',
            'line_subtotal' => -100.0,
            'line_total' => -90.0,
            'line_tax' => -22.5,
        ]);

        $items = WC_Twoinc_Helper::get_line_items([$line_item], [], [], new StubOrder(), true);

        TinyAssert::same(1, count($items));
        TinyAssert::same('-10.00', $items[0]['discount_amount']);
    }

    // ── FX conversion layer (TWO-25104) ────────────────────────────────

    /**
     * Gateway fake for the FX layer: injectable platform minimum and
     * options, canned /refdata/v1/fx-rates responses consumed as a queue
     * (last entry sticky), and a request counter for over-fetch
     * assertions. Any other endpoint errors — the FX layer must never
     * stray off its own endpoint.
     *
     * No `: WC_Twoinc` return type — that widens the anonymous class away
     * and static analysis then cannot see $fx_requests on the returned
     * object. Returning it untyped lets the exact anon class be inferred.
     */
    private static function fxGateway(?array $platform_minimum, array $fx_responses, array $options = [])
    {
        return new class ($platform_minimum, $fx_responses, $options) extends WC_Twoinc {
            private $test_platform_minimum;
            private $fx_responses;
            private $options;
            public $fx_requests = 0;
            /** @var array<int,array{endpoint:string,payload:array}> non-FX requests, for payload assertions */
            public $requests = [];

            public function __construct($platform_minimum, $fx_responses, $options)
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
                $this->test_platform_minimum = $platform_minimum;
                $this->fx_responses = $fx_responses;
                $this->options = $options;
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function get_platform_minimum_order()
            {
                return $this->test_platform_minimum;
            }

            public function get_merchant_available_terms(): array
            {
                return [14, 30, 60, 90];
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                if (strpos($endpoint, '/refdata/v1/fx-rates') !== 0) {
                    $this->requests[] = ['endpoint' => $endpoint, 'payload' => $payload];
                    return new WP_Error();
                }
                $this->fx_requests++;
                if (count($this->fx_responses) > 1) {
                    return array_shift($this->fx_responses);
                }
                return $this->fx_responses[0] ?? new WP_Error();
            }
        };
    }

    private static function fxOk(array $rates, string $as_of = '2026-07-14'): array
    {
        return [
            'response' => ['code' => 200],
            'body' => json_encode(['base' => 'EUR', 'as_of' => $as_of, 'rates' => $rates]),
        ];
    }

    /** The EUR-pivot fixture: 1 NOK = 0.085 EUR, 1 SEK = 0.088 EUR. */
    private const FX_TABLE = ['NOK' => 0.085, 'SEK' => 0.088];

    /**
     * Age the stored FX table past the freshness window on BOTH signals
     * (the freshness transient and the durable fetched_at fallback that
     * covers object-cache eviction of the transient) — simulates "6h+
     * later" for tests that need a genuinely stale table, as opposed to
     * merely an evicted transient.
     */
    private static function ageStoredFxTable(): void
    {
        delete_transient(WC_Twoinc_FX::fresh_transient_key());
        $raw = $GLOBALS['__twoinc_test_options'][WC_Twoinc_FX::option_key()] ?? null;
        TinyAssert::true($raw !== null, 'ageStoredFxTable requires a table already stored');
        $table = json_decode($raw, true);
        $table['fetched_at'] = time() - WC_Twoinc_FX::REFRESH_INTERVAL - WC_Twoinc_FX::FRESHNESS_GRACE - 1;
        $GLOBALS['__twoinc_test_options'][WC_Twoinc_FX::option_key()] = json_encode($table);
    }

    /**
     * Assert the StubWcLogger recorded a message at $level containing
     * $needle. Withholding a payment method (or a surcharge) is invisible
     * to the merchant, so the LEVEL is part of the contract, not decoration
     * — an error condition reported at warning is a missed signal.
     */
    private static function assertLogged(string $level, string $needle): void
    {
        foreach ($GLOBALS['__twoinc_test_logs'] as $entry) {
            if ($entry['level'] === $level && strpos($entry['message'], $needle) !== false) {
                return;
            }
        }
        throw new RuntimeException(
            'Expected a ' . $level . '-level log containing ' . var_export($needle, true)
            . '; got ' . var_export($GLOBALS['__twoinc_test_logs'], true)
        );
    }

    private static function assertClose(float $expected, $actual, string $message = ''): void
    {
        TinyAssert::true(
            is_float($actual) && abs($expected - $actual) < 1e-9,
            $message !== '' ? $message : 'Expected ~' . $expected . ', got ' . var_export($actual, true)
        );
    }

    private static function testFxSameCurrencyShortCircuitsWithoutNetwork(): void
    {
        // Same-currency conversion is identity and must not touch the
        // cache or the network — single-currency stores never pay for FX.
        $gateway = self::fxGateway(null, []);
        TinyAssert::same(1.0, WC_Twoinc_FX::get_rate($gateway, 'EUR', 'EUR'));
        TinyAssert::same(1.0, WC_Twoinc_FX::get_rate($gateway, 'nok', 'NOK'));
        TinyAssert::same(0, $gateway->fx_requests);
    }

    private static function testFxCrossRatesFromEurPivotTable(): void
    {
        $gateway = self::fxGateway(null, [self::fxOk(self::FX_TABLE)]);

        // Cross rate through the EUR pivot: units of `to` per one `from`
        // is eur_value(from) / eur_value(to) — the endpoint's own formula.
        self::assertClose(0.085 / 0.088, WC_Twoinc_FX::get_rate($gateway, 'NOK', 'SEK'));
        // The base itself is 1 by definition, in both directions.
        self::assertClose(1 / 0.085, WC_Twoinc_FX::get_rate($gateway, 'EUR', 'NOK'));
        self::assertClose(0.085, WC_Twoinc_FX::get_rate($gateway, 'NOK', 'EUR'));
        // The whole table arrived on one fetch: no per-pair requests.
        TinyAssert::same(1, $gateway->fx_requests);
        // convert() is rate * amount, unrounded.
        self::assertClose(100 * 0.085, WC_Twoinc_FX::convert($gateway, 100.0, 'NOK', 'EUR'));
    }

    private static function testFxFreshCacheServesAcrossRequestsWithoutRefetch(): void
    {
        $gateway = self::fxGateway(null, [self::fxOk(self::FX_TABLE)]);
        WC_Twoinc_FX::get_rate($gateway, 'NOK', 'EUR');
        TinyAssert::same(1, $gateway->fx_requests);
        TinyAssert::same('2026-07-14', WC_Twoinc_FX::get_as_of($gateway));

        // A new PHP request (request memo gone) within the 6h freshness
        // window is served from the stored table — no HTTP.
        WC_Twoinc_FX::reset_request_cache();
        self::assertClose(0.085, WC_Twoinc_FX::get_rate($gateway, 'NOK', 'EUR'));
        TinyAssert::same(1, $gateway->fx_requests);
    }

    private static function testFxStaleRefreshFailureFallsBackToLastKnownGood(): void
    {
        // Seed the durable cache.
        $seeder = self::fxGateway(null, [self::fxOk(self::FX_TABLE)]);
        WC_Twoinc_FX::get_rate($seeder, 'NOK', 'EUR');

        // 6h later (freshness transient lapsed) the rates API is down: the
        // refresh attempt fails and conversion falls back to the stored
        // last-known-good table rather than flapping to null.
        WC_Twoinc_FX::reset_request_cache();
        self::ageStoredFxTable();
        $failing = self::fxGateway(null, [new WP_Error()]);
        self::assertClose(0.085, WC_Twoinc_FX::get_rate($failing, 'NOK', 'EUR'));
        TinyAssert::same(1, $failing->fx_requests);

        // The failure arms the retry throttle: the next request cycle must
        // not hammer the API again.
        WC_Twoinc_FX::reset_request_cache();
        self::assertClose(0.085, WC_Twoinc_FX::get_rate($failing, 'NOK', 'EUR'));
        TinyAssert::same(1, $failing->fx_requests);
    }

    private static function testFxMalformedResponsesAreRejected(): void
    {
        // Non-JSON body.
        $gateway = self::fxGateway(null, [['response' => ['code' => 200], 'body' => 'not json']]);
        TinyAssert::same(null, WC_Twoinc_FX::get_rate($gateway, 'NOK', 'EUR'));

        // Rates present but all garbage (zero/negative/non-numeric) — a
        // poisoned table must not be stored as last-known-good.
        WC_Twoinc_FX::reset_request_cache();
        $gateway = self::fxGateway(null, [[
            'response' => ['code' => 200],
            'body' => json_encode(['base' => 'EUR', 'rates' => ['NOK' => 0, 'SEK' => -1, 'DKK' => 'x']]),
        ]]);
        TinyAssert::same(null, WC_Twoinc_FX::get_rate($gateway, 'NOK', 'EUR'));
        TinyAssert::same(false, get_option(WC_Twoinc_FX::option_key()));

        // Non-2xx.
        WC_Twoinc_FX::reset_request_cache();
        $gateway = self::fxGateway(null, [['response' => ['code' => 500], 'body' => '']]);
        TinyAssert::same(null, WC_Twoinc_FX::get_rate($gateway, 'NOK', 'EUR'));
    }

    private static function testFxUncachedCurrencyRefetchesOnceThenConcludes(): void
    {
        // Seed a STALE table (freshness transient expired) that carries
        // NOK but not DKK: a currency missing from a stale table is
        // inconclusive (a newer fetch might carry it), so one live
        // re-fetch is worth it before giving up.
        $seeder = self::fxGateway(null, [self::fxOk(['NOK' => 0.085])]);
        WC_Twoinc_FX::get_rate($seeder, 'NOK', 'EUR');
        self::ageStoredFxTable();

        WC_Twoinc_FX::reset_request_cache();
        $gateway = self::fxGateway(null, [self::fxOk(['NOK' => 0.085, 'DKK' => 0.134])]);
        self::assertClose(0.134 / 0.085, WC_Twoinc_FX::get_rate($gateway, 'DKK', 'NOK'));
        TinyAssert::same(1, $gateway->fx_requests);

        // A currency still absent after that re-fetch is genuinely
        // unsupported: null, and no further request in the same cycle.
        TinyAssert::same(null, WC_Twoinc_FX::get_rate($gateway, 'XXX', 'NOK'));
        TinyAssert::same(1, $gateway->fx_requests);
    }

    private static function testFxFreshTableMissingCurrencyDoesNotRefetch(): void
    {
        // A currency missing from a table that is ALREADY FRESH must not
        // trigger a re-fetch. The endpoint always returns its complete table,
        // so "fresh but missing DKK" already conclusively means DKK is
        // unsupported — re-fetching would repeat that same conclusion on
        // every request for every buyer in that currency (an unbounded
        // synchronous-fetch loop disguised as a cache).
        $seeder = self::fxGateway(null, [self::fxOk(['NOK' => 0.085])]);
        WC_Twoinc_FX::get_rate($seeder, 'NOK', 'EUR');

        WC_Twoinc_FX::reset_request_cache();
        $gateway = self::fxGateway(null, [self::fxOk(['NOK' => 0.085, 'DKK' => 0.134])]);
        TinyAssert::same(null, WC_Twoinc_FX::get_rate($gateway, 'DKK', 'NOK'));
        TinyAssert::same(0, $gateway->fx_requests, 'a fresh table must not be re-fetched for a currency it conclusively lacks');

        // Across many simulated requests in the same unsupported
        // currency, still zero fetches — this was the reproduced
        // per-request fetch storm.
        for ($i = 0; $i < 5; $i++) {
            WC_Twoinc_FX::reset_request_cache();
            TinyAssert::same(null, WC_Twoinc_FX::get_rate($gateway, 'DKK', 'NOK'));
        }
        TinyAssert::same(0, $gateway->fx_requests);
    }

    private static function testFxCorruptedStoredTableIsRejectedNotFatal(): void
    {
        // A table can reach wp_options by a route other than fetch_table
        // (a DB import, an older/newer plugin version's shape, manual
        // editing). A poisoned rate — zero, negative, or non-numeric —
        // must be dropped on read, not divided against: reproduced as a
        // DivisionByZeroError before the fix.
        $GLOBALS['__twoinc_test_options'][WC_Twoinc_FX::option_key()] = json_encode([
            'base' => 'EUR',
            'rates' => ['NOK' => 0, 'SEK' => -1, 'DKK' => 'not-a-number'],
            'as_of' => '2026-07-14',
            'fetched_at' => time(),
        ]);
        $gateway = self::fxGateway(null, []);
        TinyAssert::same(null, WC_Twoinc_FX::get_rate($gateway, 'NOK', 'EUR'));
        TinyAssert::same(null, WC_Twoinc_FX::get_rate($gateway, 'SEK', 'DKK'));

        // A valid entry alongside garbage entries is still usable — only
        // the poisoned keys are dropped, not the whole table.
        $GLOBALS['__twoinc_test_options'][WC_Twoinc_FX::option_key()] = json_encode([
            'base' => 'EUR',
            'rates' => ['NOK' => 0.085, 'SEK' => -1],
            'as_of' => '2026-07-14',
            'fetched_at' => time(),
        ]);
        WC_Twoinc_FX::reset_request_cache();
        self::assertClose(0.085, WC_Twoinc_FX::get_rate(self::fxGateway(null, []), 'NOK', 'EUR'));
    }

    private static function testFxDuplicateScheduleGuardedByUniqueFlag(): void
    {
        // Two concurrent requests in the cold state (nothing scheduled
        // yet) both observe "not scheduled" before either schedules — the
        // has-scheduled-action check is not atomic with the schedule
        // call. $unique = true is what prevents a duplicate recurring
        // series from being created; assert it is actually passed.
        WC_Twoinc_FX::maybe_schedule_refresh();
        TinyAssert::same(1, count($GLOBALS['__twoinc_test_as_schedule_calls']));
        TinyAssert::same(true, $GLOBALS['__twoinc_test_as_schedule_calls'][0]['unique']);
        TinyAssert::same(WC_Twoinc_FX::refresh_hook(), $GLOBALS['__twoinc_test_as_schedule_calls'][0]['hook']);

        // Already scheduled: a second call is a no-op.
        WC_Twoinc_FX::maybe_schedule_refresh();
        TinyAssert::same(1, count($GLOBALS['__twoinc_test_as_schedule_calls']));
    }

    private static function testFxFirstScheduledRunIsNearTermNotOneIntervalOut(): void
    {
        // Cold install: the first run of the recurring series must be
        // near-term so the cache is warm before any realistic first
        // checkout. Scheduling it a full REFRESH_INTERVAL out (the
        // pre-TWO-25183 behaviour) left six hours in which the first
        // cross-currency checkout paid a synchronous fetch, or failed its
        // gate closed when that fetch failed.
        $before = time();
        WC_Twoinc_FX::maybe_schedule_refresh();
        $call = $GLOBALS['__twoinc_test_as_schedule_calls'][0];

        TinyAssert::true($call['timestamp'] <= $before + WC_Twoinc_FX::INITIAL_REFRESH_DELAY);
        TinyAssert::true($call['timestamp'] < $before + WC_Twoinc_FX::REFRESH_INTERVAL);
        // The cadence itself is unchanged — only the first run moved.
        TinyAssert::same(WC_Twoinc_FX::REFRESH_INTERVAL, $call['interval']);
        // Anti-stampede guarantee must survive the change.
        TinyAssert::same(true, $call['unique']);
    }

    private static function testFxColdCacheFetchesOnceAndFailureThrottlesRetries(): void
    {
        // Nothing ever stored (cold install, scheduled warm-up not run
        // yet): a conversion fetches inline rather than concluding "no
        // rates".
        TinyAssert::same(false, get_option(WC_Twoinc_FX::option_key()));
        $gateway = self::fxGateway(null, [self::fxOk(self::FX_TABLE)]);
        self::assertClose(0.085, WC_Twoinc_FX::get_rate($gateway, 'NOK', 'EUR'));
        TinyAssert::same(1, $gateway->fx_requests);

        // Cold cache and a dead API: one attempt, then the retry throttle
        // (FAILURE_RETRY_WINDOW) holds off further attempts across request
        // cycles — a flapping API must not be hammered once per conversion.
        delete_option(WC_Twoinc_FX::option_key());
        delete_transient(WC_Twoinc_FX::fresh_transient_key());
        delete_transient(WC_Twoinc_FX::retry_transient_key());
        WC_Twoinc_FX::reset_request_cache();
        $failing = self::fxGateway(null, [new WP_Error(), new WP_Error(), new WP_Error()]);
        TinyAssert::same(null, WC_Twoinc_FX::get_rate($failing, 'NOK', 'EUR'));
        TinyAssert::same(1, $failing->fx_requests);
        WC_Twoinc_FX::reset_request_cache();
        TinyAssert::same(null, WC_Twoinc_FX::get_rate($failing, 'NOK', 'EUR'));
        TinyAssert::same(1, $failing->fx_requests);
    }

    private static function testFxGateFailsClosedWhenNoRateEverFetched(): void
    {
        // Cross-currency basket, rates API down, nothing ever cached: the
        // basket cannot be proven to satisfy the funding partner's
        // minimum — the gateway is removed (fail closed, as before
        // TWO-25104, when any cross-currency basket failed closed).
        self::useTestbrand();
        WC()->cart = new StubCart(10000.0);
        WC()->customer = new StubCustomer('NL');
        $GLOBALS['__twoinc_test_currency'] = 'NOK';

        $gateway = self::fxGateway(self::EUR_250_NET, [new WP_Error()]);
        $result = $gateway->apply_brand_availability_gate(['woocommerce-gateway-testbrand' => 'gw']);
        TinyAssert::true(!isset($result['woocommerce-gateway-testbrand']));
    }

    private static function testFxGateConvertsBasketAcrossCurrencies(): void
    {
        // The cross-currency scenario the ticket demands: a NOK basket
        // judged against a EUR minimum via the endpoint rate. 250 EUR net
        // at 1 NOK = 0.085 EUR is 2941.18 NOK.
        self::useTestbrand();
        WC()->customer = new StubCustomer('NL');
        $GLOBALS['__twoinc_test_currency'] = 'NOK';
        $gateways = ['woocommerce-gateway-testbrand' => 'gw'];

        // 3000 NOK net → 255 EUR ≥ 250: offered.
        WC()->cart = new StubCart(3000.0);
        $gateway = self::fxGateway(self::EUR_250_NET, [self::fxOk(self::FX_TABLE)]);
        $result = $gateway->apply_brand_availability_gate($gateways);
        TinyAssert::same('gw', $result['woocommerce-gateway-testbrand']);

        // 2900 NOK net → 246.50 EUR < 250: removed.
        WC()->cart = new StubCart(2900.0);
        WC_Twoinc_FX::reset_request_cache();
        $result = $gateway->apply_brand_availability_gate($gateways);
        TinyAssert::true(!isset($result['woocommerce-gateway-testbrand']));
    }

    private static function testFxGateUsesLastKnownGoodOnApiFailure(): void
    {
        // A basket that passes on cached rates keeps passing while the
        // rates API is down — gates run on last-known-good, so a transient
        // outage never flaps the gateway off checkout.
        self::useTestbrand();
        WC()->customer = new StubCustomer('NL');
        $GLOBALS['__twoinc_test_currency'] = 'NOK';
        WC()->cart = new StubCart(3000.0);

        $seeder = self::fxGateway(null, [self::fxOk(self::FX_TABLE)]);
        WC_Twoinc_FX::get_rate($seeder, 'NOK', 'EUR');

        WC_Twoinc_FX::reset_request_cache();
        self::ageStoredFxTable();
        $gateway = self::fxGateway(self::EUR_250_NET, [new WP_Error()]);
        $result = $gateway->apply_brand_availability_gate(['woocommerce-gateway-testbrand' => 'gw']);
        TinyAssert::same('gw', $result['woocommerce-gateway-testbrand']);
    }

    private static function testFxMerchantMinimumJudgedAcrossCurrencies(): void
    {
        // The merchant's own minimum (store currency EUR) now judges a
        // NOK basket via FX instead of failing open on the mismatch.
        WC()->customer = new StubCustomer('NO');
        $GLOBALS['__twoinc_test_currency'] = 'NOK';
        $gateways = ['woocommerce-gateway-tillit' => 'gw'];

        // 6000 NOK → 510 EUR ≥ 500: offered.
        WC()->cart = new StubCart(6000.0);
        $gateway = self::fxGateway(null, [self::fxOk(self::FX_TABLE)], ['merchant_minimum_order' => '500']);
        $result = $gateway->apply_brand_availability_gate($gateways);
        TinyAssert::same('gw', $result['woocommerce-gateway-tillit']);

        // 5800 NOK → 493 EUR < 500: removed.
        WC()->cart = new StubCart(5800.0);
        WC_Twoinc_FX::reset_request_cache();
        $result = $gateway->apply_brand_availability_gate($gateways);
        TinyAssert::true(!isset($result['woocommerce-gateway-tillit']));

        // No rate ever fetched: fail closed (TWO-25104 semantics — the
        // pre-FX fail-open on the merchant's bar is gone; an unprovable
        // basket is not offered the gateway).
        $GLOBALS['__twoinc_test_options'] = [];
        $GLOBALS['__twoinc_test_transients'] = [];
        WC_Twoinc_FX::reset_request_cache();
        WC()->cart = new StubCart(6000.0);
        $gateway = self::fxGateway(null, [new WP_Error()], ['merchant_minimum_order' => '500']);
        $result = $gateway->apply_brand_availability_gate($gateways);
        TinyAssert::true(!isset($result['woocommerce-gateway-tillit']));
    }

    private static function testBuyerFeeShareConvertsFixedAndCapAcrossCurrencies(): void
    {
        // Fixed surcharge and cap are configured in the store currency
        // (EUR) and must reach the pricing request in the active checkout
        // currency (NOK) at the endpoint rate: 1 EUR = 1/0.085 NOK.
        $GLOBALS['__twoinc_test_currency'] = 'NOK';
        $gateway = self::fxGateway(null, [self::fxOk(self::FX_TABLE)], [
            'surcharge_type' => 'fixed_and_percentage',
            'surcharge_grid' => [30 => ['fixed' => 2.5, 'percentage' => 1.5, 'limit' => 10.0]],
        ]);

        $share = WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30);
        TinyAssert::same(29.41, $share['surcharge'], 'fixed 2.50 EUR at 1/0.085 is 29.41 NOK');
        TinyAssert::same(117.65, $share['cap'], 'cap 10.00 EUR at 1/0.085 is 117.65 NOK');
        // The percentage component is currency-agnostic and untouched.
        TinyAssert::same(1.5, $share['percentage']);
    }

    private static function testBuyerFeeShareFailsClosedWhenNoRateAvailable(): void
    {
        // No rate ever fetched: a wrong-currency amount must never be sent,
        // so no fee block is produced. This is the defence-in-depth
        // backstop — TWO-25269's real answer is the availability gate
        // withholding the method (see the gate tests below) — and it is
        // reported at ERROR level, because a silently dropped surcharge
        // charges the buyer nothing and tells nobody.
        $GLOBALS['__twoinc_test_currency'] = 'NOK';
        $gateway = self::fxGateway(null, [new WP_Error()], [
            'surcharge_type' => 'fixed_and_percentage',
            'surcharge_grid' => [30 => ['fixed' => 2.5, 'percentage' => 1.5, 'limit' => 10.0]],
        ]);
        TinyAssert::same(null, WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30));
        self::assertLogged('error', 'no FX rate to convert configured EUR amounts to checkout currency NOK');
    }

    private static function testGateWithholdsMethodWhenSurchargeCurrencyUnquotable(): void
    {
        // TWO-25269: the fail-CLOSED answer. Surcharge enabled, store
        // currency (EUR) diverges from checkout (NOK), a term carries a
        // monetary component, and no rate exists -> the payment method is
        // withheld outright rather than the surcharge silently vanishing.
        $GLOBALS['__twoinc_test_currency'] = 'NOK';
        $gateway = self::fxGateway(null, [new WP_Error()], [
            'payment_terms_days' => [30],
            'surcharge_type' => 'fixed_and_percentage',
            'surcharge_grid' => [30 => ['fixed' => 2.5, 'percentage' => 1.5, 'limit' => 10.0]],
        ]);
        $result = $gateway->apply_brand_availability_gate(['woocommerce-gateway-tillit' => 'gw']);
        TinyAssert::true(!isset($result['woocommerce-gateway-tillit']), 'unquotable surcharge withholds the method');
        self::assertLogged('error', 'no FX rate for the configured EUR surcharge amounts in checkout currency NOK');
    }

    private static function testGateKeepsMethodWhenSurchargeIsPercentageOnly(): void
    {
        // The FX gate must not over-reject: a percentage-only surcharge is
        // currency-agnostic, so an unavailable rate is irrelevant to it and
        // the method stays offered even across currencies.
        $GLOBALS['__twoinc_test_currency'] = 'NOK';
        $gateway = self::fxGateway(null, [new WP_Error()], [
            'payment_terms_days' => [30],
            'surcharge_type' => 'percentage',
            'surcharge_grid' => [30 => ['percentage' => 1.5]],
        ]);
        $result = $gateway->apply_brand_availability_gate(['woocommerce-gateway-tillit' => 'gw']);
        TinyAssert::same('gw', $result['woocommerce-gateway-tillit']);
        TinyAssert::same(0, $gateway->fx_requests, 'a percentage-only grid must never consult the FX layer');
    }

    private static function testGateFxCheckAppliesWhereTheBasketIsNotJudged(): void
    {
        // Whether a rate exists does not depend on a basket, so the FX check
        // sits ahead of every gate that judges one — including the admin
        // exemption, where an order composed by hand must not carry a
        // silently absent surcharge.
        $GLOBALS['__twoinc_test_currency'] = 'NOK';
        $GLOBALS['__twoinc_test_is_admin'] = true;
        try {
            $gateway = self::fxGateway(null, [new WP_Error()], [
                'payment_terms_days' => [30],
                'surcharge_type' => 'fixed',
                'surcharge_grid' => [30 => ['fixed' => 2.5]],
            ]);
            $result = $gateway->apply_brand_availability_gate(['woocommerce-gateway-tillit' => 'gw']);
            TinyAssert::true(!isset($result['woocommerce-gateway-tillit']), 'wp-admin must still be FX-gated');
        } finally {
            unset($GLOBALS['__twoinc_test_is_admin']);
        }
    }

    private static function testGateKeepsMethodWhenTheOnlyMonetaryComponentIsAZeroCap(): void
    {
        // Sharper than the percentage-only case above. A stored cap of 0 is
        // relayed rather than dropped now (TWO-25289), so it reaches the FX
        // gate where it never used to - and this gate WITHHOLDS the payment
        // method. Without exempting zero from the FX requirement, one term
        // carrying a zero cap took Two offline for the whole checkout over a
        // conversion with no work to do: 0 is 0 in every currency.
        $GLOBALS['__twoinc_test_currency'] = 'NOK';
        $gateway = self::fxGateway(null, [new WP_Error()], [
            'payment_terms_days' => [30],
            'surcharge_type' => 'percentage',
            // A REAL stored zero, not a blank. The admin grid refuses this
            // now, but rows stored before that validation existed are
            // deliberately not migrated.
            'surcharge_grid' => [30 => ['percentage' => 1.5, 'limit' => '0']],
        ]);
        $result = $gateway->apply_brand_availability_gate(['woocommerce-gateway-tillit' => 'gw']);
        TinyAssert::true(
            isset($result['woocommerce-gateway-tillit']),
            'a zero cap needs no FX rate and must never withhold the method'
        );
        TinyAssert::same(0, $gateway->fx_requests, 'a zero cap must not even trigger a rate lookup');
        foreach ($GLOBALS['__twoinc_test_logs'] as $entry) {
            TinyAssert::true(
                $entry['level'] !== 'error',
                'a zero cap is not a fail-closed condition: nothing may be logged at error'
            );
        }

        // And the fee block still carries the zero cap verbatim.
        $share = WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30);
        TinyAssert::same(0.0, $share['cap'], 'the zero cap is still relayed, uncoverted');
    }

    private static function testBuyerFeeShareTreatsANegativeStoredCapAsAbsent(): void
    {
        // Dropping the `> 0` filter to let a zero through must not also let a
        // NEGATIVE through. A negative cap is nonsense the admin grid rejects,
        // so it can only arrive by a hand edit or an import - the same routes
        // cited as the reason for relaying a stored zero - and relaying
        // `cap => -10.0` would be refused upstream. Absent, as before.
        $gateway = self::fxGateway(null, [], [
            'surcharge_type' => 'fixed_and_percentage',
            'surcharge_grid' => [30 => ['fixed' => 2.5, 'percentage' => 1.5, 'limit' => '-10']],
        ]);
        $share = WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30);
        TinyAssert::true(!isset($share['cap']), 'a negative stored cap must never be relayed');
        TinyAssert::same(2.5, $share['surcharge'], 'the rest of the row is unaffected');
    }

    private static function testBuyerFeeShareSameCurrencyNeverTouchesFx(): void
    {
        // Regression pin for single-currency stores: amounts pass through
        // exactly as configured and the FX layer is never consulted.
        $gateway = self::fxGateway(null, [], [
            'surcharge_type' => 'fixed_and_percentage',
            'surcharge_grid' => [30 => ['fixed' => 2.5, 'percentage' => 1.5, 'limit' => 10.0]],
        ]);
        $share = WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30);
        TinyAssert::same(2.5, $share['surcharge']);
        TinyAssert::same(10.0, $share['cap']);
        TinyAssert::same(0, $gateway->fx_requests);
    }

    private static function testBuyerFeeShareRelaysAConfiguredZeroCapVerbatim(): void
    {
        // A cap of exactly 0 STORED against a term is relayed as cap => 0.0,
        // not normalised to absent (TWO-25289). This boundary used to apply a
        // `> 0` filter, so a stored 0 became "no cap" and the percentage went
        // out UNCAPPED — an overcharge, and the opposite of the merchant's
        // instruction. The admin grid now refuses a zero cap, but a 0 can
        // still arrive by a route the grid does not police (a row stored
        // before that validation existed, `wp option update`, an import), and
        // those must not be relayed uncapped either.
        $gateway = self::fxGateway(null, [], [
            'surcharge_type' => 'fixed_and_percentage',
            'surcharge_grid' => [30 => ['fixed' => 2.5, 'percentage' => 1.5, 'limit' => '0']],
        ]);
        $share = WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30);
        TinyAssert::true(array_key_exists('cap', $share), 'a stored zero cap must not be dropped from the payload');
        TinyAssert::same(0.0, $share['cap'], 'a stored zero cap is relayed as 0, never as "no cap"');
        // The fixed fee is still SENT alongside it. The cap bounds the whole
        // fee line, so the API is the thing that zeroes this - the plugin must
        // not pre-empt that by withholding the fixed fee, or the two sides
        // would disagree about what was asked for. This interaction is the
        // stated rationale for refusing a zero cap at entry, so assert it.
        TinyAssert::same(2.5, $share['surcharge'], 'the fixed fee is still relayed beside a zero cap');
        TinyAssert::same(0, $gateway->fx_requests, 'same-currency stores never reach the FX layer');
    }

    private static function testBuyerFeeShareRoundsMonetaryValuesToTwoDecimalPlaces(): void
    {
        // The pricing API refuses a monetary value finer than two decimal
        // places rather than rounding it, so an over-precise configured
        // amount was rejected upstream and surfaced to the buyer as a
        // generic error (TWO-25289). Two decimals fixed, deliberately NOT
        // wc_get_price_decimals(): a store configured for 3 or 4 price
        // decimals would otherwise have its surcharge request refused.
        $gateway = self::fxGateway(null, [], [
            'surcharge_type' => 'fixed_and_percentage',
            'surcharge_grid' => [30 => ['fixed' => 10.999, 'percentage' => 1.5, 'limit' => 20.005]],
        ]);
        $share = WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30);
        TinyAssert::same(11.0, $share['surcharge'], 'the fixed fee is rounded to 2dp before the request');
        TinyAssert::same(20.01, $share['cap'], 'the cap is rounded to 2dp before the request');
        TinyAssert::same(0, $gateway->fx_requests, 'no conversion involved: this is the same-currency path');

        // And on the converted path, where the arithmetic itself produces
        // more precision than the API accepts: 10.00 EUR at 1/0.085 is
        // 117.6470... NOK.
        $GLOBALS['__twoinc_test_currency'] = 'NOK';
        $converting = self::fxGateway(null, [self::fxOk(['NOK' => 0.085])], [
            'payment_terms_days' => [30],
            'surcharge_type' => 'fixed_and_percentage',
            // Distinct inputs, so a cap/surcharge swap cannot pass:
            // 10.00 EUR -> 117.65 NOK, 20.00 EUR -> 235.29 NOK.
            'surcharge_grid' => [30 => ['fixed' => 20.0, 'percentage' => 1.5, 'limit' => 10.0]],
        ]);
        $converted = WC_Twoinc_Payment_Terms::build_buyer_fee_share($converting, 30);
        TinyAssert::same(117.65, $converted['cap'], 'the converted cap is rounded to 2dp');
        TinyAssert::same(235.29, $converted['surcharge'], 'the converted fixed fee is rounded to 2dp');
        TinyAssert::true($converting->fx_requests > 0, 'the conversion path must really have run');
    }

    private static function testFeeRequestGrossAmountIsRoundedToTwoDecimalPlaces(): void
    {
        // gross_amount travels in the SAME payload as cap and surcharge, and
        // the API refuses any of them finer than 2dp. It used to be rounded
        // with WC_Twoinc_Helper::round_amt(), i.e. wc_get_price_decimals(), so
        // a store configured for 3 or 4 price decimals had the whole request
        // refused - the exact failure the cap/surcharge rounding fixes, on the
        // sibling field (TWO-25289).
        $GLOBALS['__twoinc_test_price_decimals'] = 4;
        try {
            $gateway = self::fxGateway(null, [], [
                'payment_terms_days' => [30],
                'surcharge_type' => 'percentage',
                'surcharge_grid' => [30 => ['percentage' => 1.5]],
            ]);
            WC_Twoinc_Payment_Terms::fetch_term_fee($gateway, 30, 100.12345, 'NO');
            $pricing = null;
            foreach ($gateway->requests as $request) {
                if ($request['endpoint'] === '/v1/pricing/order/fee') {
                    $pricing = $request['payload'];
                }
            }
            TinyAssert::true(is_array($pricing), 'the pricing quote must have been requested');
            TinyAssert::same('100.12', $pricing['gross_amount'], 'gross_amount is 2dp regardless of store price precision');
        } finally {
            unset($GLOBALS['__twoinc_test_price_decimals']);
        }
    }

    /**
     * Gateway fake for the term-fee cross-request cache tests: counts
     * make_request calls and serves canned pricing responses off a queue,
     * so a test can call fetch_term_fee() twice, reset_fee_cache() between
     * (simulating a fresh PHP request while leaving the transient store
     * intact), and assert whether a second HTTP call happened.
     */
    private static function termFeeGateway(array $options, array $responses): WC_Payment_Gateway
    {
        return new class ($options, $responses) extends WC_Payment_Gateway {
            private $options;
            private $responses;
            public $make_request_calls = 0;

            public function __construct($options, $responses)
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
                $this->options = $options;
                $this->responses = $responses;
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function get_merchant_available_terms(): array
            {
                return [30];
            }

            public function get_merchant_default_term(): ?int
            {
                return null;
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                $this->make_request_calls++;
                return array_shift($this->responses);
            }
        };
    }

    private static function termFeeOk(string $buyer_fee_share, string $currency = 'EUR'): array
    {
        return [
            'response' => ['code' => 200],
            'body' => json_encode(['buyer_fee_share' => $buyer_fee_share, 'currency' => $currency]),
        ];
    }

    private static function termFeeSettings(): array
    {
        return [
            'payment_terms_days' => [30],
            'surcharge_type' => 'percentage',
            'surcharge_grid' => [30 => ['percentage' => 1.5]],
        ];
    }

    /**
     * Repeated interactions within the same cart state (opening/closing the
     * chip UI, a re-render) must reuse the cached quote rather than re-calling
     * the API — the core requirement this cache exists for.
     */
    private static function testTermFeeServedFromCacheAcrossRequestsOnUnchangedCartState(): void
    {
        $gateway = self::termFeeGateway(self::termFeeSettings(), [self::termFeeOk('1.50')]);
        $first = WC_Twoinc_Payment_Terms::fetch_term_fee($gateway, 30, 100.0, 'NO');
        TinyAssert::same('1.50', $first['buyer_fee_share']);
        TinyAssert::same(1, $gateway->make_request_calls);

        // Simulate a fresh PHP request: the per-request memo is gone, only
        // the persistent (transient) cache remains.
        WC_Twoinc_Payment_Terms::reset_fee_cache();
        $second = WC_Twoinc_Payment_Terms::fetch_term_fee($gateway, 30, 100.0, 'NO');
        TinyAssert::same('1.50', $second['buyer_fee_share']);
        TinyAssert::same(1, $gateway->make_request_calls, 'unchanged cart state must be served from cache, no second HTTP call');
    }

    /**
     * A cart total change is exactly the kind of state change the cache
     * must NOT survive — a stale quote for the old total would misprice
     * the fee. Mutation-provable: a cache key that omitted gross_amount
     * would wrongly hit here and this assertion would fail.
     */
    private static function testTermFeeCacheMissesOnCartTotalChange(): void
    {
        $gateway = self::termFeeGateway(self::termFeeSettings(), [self::termFeeOk('1.50'), self::termFeeOk('3.00')]);
        WC_Twoinc_Payment_Terms::fetch_term_fee($gateway, 30, 100.0, 'NO');
        WC_Twoinc_Payment_Terms::reset_fee_cache();

        $changed = WC_Twoinc_Payment_Terms::fetch_term_fee($gateway, 30, 200.0, 'NO');
        TinyAssert::same('3.00', $changed['buyer_fee_share']);
        TinyAssert::same(2, $gateway->make_request_calls, 'a changed cart total must miss the cache');
    }

    /** Same cart total, different checkout currency: must not share a quote priced in the other currency. */
    private static function testTermFeeCacheMissesOnCurrencyChange(): void
    {
        $gateway = self::termFeeGateway(self::termFeeSettings(), [self::termFeeOk('1.50'), self::termFeeOk('1.65', 'SEK')]);
        WC_Twoinc_Payment_Terms::fetch_term_fee($gateway, 30, 100.0, 'NO');
        WC_Twoinc_Payment_Terms::reset_fee_cache();

        $GLOBALS['__twoinc_test_currency'] = 'SEK';
        $changed = WC_Twoinc_Payment_Terms::fetch_term_fee($gateway, 30, 100.0, 'NO');
        unset($GLOBALS['__twoinc_test_currency']);
        TinyAssert::same('1.65', $changed['buyer_fee_share']);
        TinyAssert::same(2, $gateway->make_request_calls, 'a changed checkout currency must miss the cache');
    }

    /** The buyer's shipping/billing country is part of the fee calc (buyer_country_code) and must key the cache too. */
    private static function testTermFeeCacheMissesOnBuyerCountryChange(): void
    {
        $gateway = self::termFeeGateway(self::termFeeSettings(), [self::termFeeOk('1.50'), self::termFeeOk('1.55')]);
        WC_Twoinc_Payment_Terms::fetch_term_fee($gateway, 30, 100.0, 'NO');
        WC_Twoinc_Payment_Terms::reset_fee_cache();

        $changed = WC_Twoinc_Payment_Terms::fetch_term_fee($gateway, 30, 100.0, 'SE');
        TinyAssert::same('1.55', $changed['buyer_fee_share']);
        TinyAssert::same(2, $gateway->make_request_calls, 'a changed buyer country must miss the cache');
    }

    /** Distinct terms are distinct quotes (chip labels for every offered term) and must never share a cache slot. */
    private static function testTermFeeCacheMissesOnDifferentTerm(): void
    {
        $gateway = self::termFeeGateway(
            array_merge(self::termFeeSettings(), ['surcharge_grid' => [30 => ['percentage' => 1.5], 60 => ['percentage' => 2.5]]]),
            [self::termFeeOk('1.50'), self::termFeeOk('2.50')]
        );
        WC_Twoinc_Payment_Terms::fetch_term_fee($gateway, 30, 100.0, 'NO');
        WC_Twoinc_Payment_Terms::reset_fee_cache();

        $other_term = WC_Twoinc_Payment_Terms::fetch_term_fee($gateway, 60, 100.0, 'NO');
        TinyAssert::same('2.50', $other_term['buyer_fee_share']);
        TinyAssert::same(2, $gateway->make_request_calls, 'a different term must miss the cache');
    }

    /**
     * A transport failure must stay request-scoped: persisting a null quote
     * across requests would mask a recoverable API blip as "no fee" for
     * the whole TTL window.
     */
    private static function testTermFeeTransportFailureNotCachedAcrossRequests(): void
    {
        $gateway = self::termFeeGateway(self::termFeeSettings(), [new WP_Error('http_request_failed', 'timed out'), self::termFeeOk('1.50')]);
        $first = WC_Twoinc_Payment_Terms::fetch_term_fee($gateway, 30, 100.0, 'NO');
        TinyAssert::same(null, $first, 'a transport failure fails soft to null');
        TinyAssert::same(1, $gateway->make_request_calls);

        WC_Twoinc_Payment_Terms::reset_fee_cache();
        $retry = WC_Twoinc_Payment_Terms::fetch_term_fee($gateway, 30, 100.0, 'NO');
        TinyAssert::same('1.50', $retry['buyer_fee_share']);
        TinyAssert::same(2, $gateway->make_request_calls, 'a prior failure must not be served from cache; the next request must retry');
    }

    /**
     * A pricing quote that failed left the order with no surcharge
     * on it, no notice and no log line, so the lost revenue was discoverable
     * only by reconciling orders against expected fees afterwards.
     */
    private static function testUnquotableSurchargeIsReportedNotSilentlyDropped(): void
    {
        $cases = [
            [new WP_Error('http_request_failed', 'timed out'), 'the pricing service could not be reached', 'a transport failure'],
            [['response' => ['code' => 503], 'body' => ''], 'the pricing service answered HTTP 503', 'a service error'],
            [['response' => ['code' => 404], 'body' => ''], 'the pricing service answered HTTP 404', 'an unexpected status'],
            [['response' => ['code' => 200], 'body' => 'not json'], 'the answer from the pricing service could not be read', 'an unreadable body'],
            [['response' => ['code' => 200], 'body' => json_encode(['currency' => 'EUR'])], 'the answer from the pricing service could not be read', 'a body carrying no fee'],
        ];

        foreach ($cases as $case) {
            list($response, $cause, $description) = $case;
            $GLOBALS['__twoinc_test_logs'] = [];
            WC_Twoinc_Payment_Terms::reset_fee_cache();
            $gateway = self::termFeeGateway(self::termFeeSettings(), [$response]);

            TinyAssert::same(null, WC_Twoinc_Payment_Terms::fetch_term_fee($gateway, 30, 100.0, 'NO'), "quote fails soft on $description");
            self::assertLogged('error', 'Surcharge for the 30-day payment term could not be quoted: ' . $cause);
            self::assertLogged('error', 'No surcharge is charged on this order.');
            TinyAssert::same(1, count($GLOBALS['__twoinc_test_logs']), "one line per failed quote on $description");
        }
    }

    /**
     * The failure line must not fire where nothing failed: a quote that resolved
     * to nothing to charge, and a term the merchant configured no surcharge
     * for, are both correct outcomes.
     */
    private static function testAResolvedZeroSurchargeIsNotReportedAsAFailure(): void
    {
        WC_Twoinc_Payment_Terms::reset_fee_cache();
        $priced = self::termFeeGateway(self::termFeeSettings(), [self::termFeeOk('0.00')]);
        TinyAssert::same('0.00', WC_Twoinc_Payment_Terms::fetch_term_fee($priced, 30, 100.0, 'NO')['buyer_fee_share']);
        TinyAssert::same(0, count($GLOBALS['__twoinc_test_logs']), 'a quote answering zero is not a failure');

        WC_Twoinc_Payment_Terms::reset_fee_cache();
        $unconfigured = self::termFeeGateway(['payment_terms_days' => [30], 'surcharge_type' => 'none'], []);
        TinyAssert::same(null, WC_Twoinc_Payment_Terms::fetch_term_fee($unconfigured, 30, 100.0, 'NO'));
        TinyAssert::same(0, count($GLOBALS['__twoinc_test_logs']), 'no surcharge configured is not a failure');

        WC_Twoinc_Payment_Terms::reset_fee_cache();
        $empty_basket = self::termFeeGateway(self::termFeeSettings(), []);
        TinyAssert::same(null, WC_Twoinc_Payment_Terms::fetch_term_fee($empty_basket, 30, 0.0, 'NO'));
        TinyAssert::same(0, count($GLOBALS['__twoinc_test_logs']), 'an empty basket is not a failure');
    }

    /**
     * The cart-fee hook drops a quote echoing a currency the basket
     * is not in — correctly, rather than mischarging — but that drop was as
     * silent as a failed quote.
     */
    /**
     * Gateway fake for the fee-quote withhold tests: a real WC_Twoinc (so
     * the availability-gate filter is reachable) serving canned pricing
     * responses off a queue.
     */
    private static function quoteGateway(array $options, array $responses)
    {
        return new class ($options, $responses) extends WC_Twoinc {
            private $options;
            private $responses;
            public $make_request_calls = 0;

            public function __construct($options, $responses)
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
                $this->options = $options;
                $this->responses = $responses;
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function get_platform_minimum_order()
            {
                return null;
            }

            public function get_merchant_available_terms(bool $refresh = false): array
            {
                return array_map('intval', $this->options['payment_terms_days'] ?? [30]);
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                if (strpos($endpoint, '/v1/pricing/order/fee') === false) {
                    return new WP_Error();
                }
                $this->make_request_calls++;
                return array_shift($this->responses) ?? new WP_Error();
            }
        };
    }

    /**
     * Gate and charge quote on the same ceiling, and neither leaves
     * the timeout to the request helper's own default.
     */
    private static function testSurchargePricingCeilingIsSharedByEveryPath(): void
    {
        $gateway = new class () extends WC_Twoinc {
            /** @var array<int,mixed> */
            public $timeouts = [];

            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_option($key, $empty_value = null)
            {
                $options = [
                    'surcharge_type' => 'percentage',
                    'payment_terms_days' => [30],
                    'surcharge_grid' => [30 => ['percentage' => 2.0]],
                ];
                return $options[$key] ?? $empty_value ?? '';
            }

            public function get_merchant_available_terms(): array
            {
                return [30];
            }

            // Defaults to null where the real helper defaults to a number: a
            // call site that passes nothing must be visible as nothing.
            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = null, $idempotency_key = null)
            {
                if (strpos($endpoint, '/v1/pricing/order/fee') === false) {
                    return new WP_Error();
                }
                $this->timeouts[] = $timeout;
                return ['response' => ['code' => 200], 'body' => json_encode(['buyer_fee_share' => '2.00', 'currency' => 'EUR'])];
            }
        };

        $cases = [
            [static function () use ($gateway) {
                WC_Twoinc_Payment_Terms::surcharge_quote_failed($gateway);
            }, 'the availability gate'],
            [static function () {
                WC_Twoinc_Payment_Terms::apply_cart_fee(new StubFeeCart());
            }, 'the charging path'],
        ];

        $helperDefault = (new ReflectionMethod(WC_Twoinc::class, 'make_request'))
            ->getParameters()[5]
            ->getDefaultValue();

        self::withGatewayInstance($gateway, static function () use ($gateway, $cases, $helperDefault) {
            $seen = [];
            foreach ($cases as $case) {
                list($invoke, $description) = $case;

                WC_Twoinc_Payment_Terms::reset_fee_cache();
                $GLOBALS['__twoinc_test_transients'] = [];
                WC()->session = new StubSession();
                WC()->session->set('chosen_payment_method', $gateway->id);
                WC()->customer = new StubCustomer('NO');
                WC()->cart = new StubFeeCart();
                $gateway->timeouts = [];

                $invoke();

                TinyAssert::true(count($gateway->timeouts) > 0, 'nothing was priced at all: ' . $description);
                foreach ($gateway->timeouts as $timeout) {
                    TinyAssert::true(is_int($timeout), 'the pricing call must carry its own ceiling: ' . $description);
                    TinyAssert::same(
                        WC_Twoinc_Payment_Terms::SURCHARGE_PRICING_TIMEOUT,
                        $timeout,
                        'the ceiling must come from the one surcharge-pricing constant: ' . $description
                    );
                    $seen[] = $timeout;
                }
            }

            TinyAssert::same(1, count(array_unique($seen)), 'gate and charge must price on one ceiling');
            TinyAssert::true(is_int($helperDefault), 'the request helper still has a default to fall through to');
        });
    }

    private static function testWrongCurrencyQuoteSaysWhyTheSurchargeIsMissing(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_option($key, $empty_value = null)
            {
                $options = [
                    'surcharge_type' => 'percentage',
                    'payment_terms_days' => [30],
                    'surcharge_grid' => [30 => ['percentage' => 2.0]],
                ];
                return $options[$key] ?? $empty_value ?? '';
            }

            public function get_merchant_available_terms(): array
            {
                return [30];
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                return ['response' => ['code' => 200], 'body' => json_encode(['buyer_fee_share' => '12.50', 'currency' => 'GBP'])];
            }
        };

        self::withGatewayInstance($gateway, static function () use ($gateway) {
            WC_Twoinc_Payment_Terms::reset_fee_cache();
            WC()->session = new StubSession();
            WC()->session->set('chosen_payment_method', $gateway->id);
            WC()->customer = new StubCustomer('US');
            $cart = new StubFeeCart();
            WC_Twoinc_Payment_Terms::apply_cart_fee($cart);

            TinyAssert::same(0, count($cart->fees), 'a wrong-currency quote must not become a cart fee');
            self::assertLogged('error', 'could not be quoted: it was quoted in GBP while the basket is in EUR');
            TinyAssert::same(1, count($GLOBALS['__twoinc_test_logs']), 'one line, not one per recalculation');

            // woocommerce_cart_calculate_fees fires on every calculate_totals()
            // and the wrong-currency quote is a cached SUCCESS, so an unlatched
            // report would log again on each of these.
            WC_Twoinc_Payment_Terms::apply_cart_fee($cart);
            WC_Twoinc_Payment_Terms::apply_cart_fee($cart);
            TinyAssert::same(1, count($GLOBALS['__twoinc_test_logs']), 'still one line after three recalculations');
        });
    }

    /**
     * A rates answer with nothing priced, or with no currency for the
     * amounts it does carry, was reported as a success, and the admin drew it
     * as a figure. Neither is renderable.
     */
    private static function testMerchantRatesRefuseAnUnrenderableAnswer(): void
    {
        $rate = ['net_terms' => 30, 'percentage_fee' => '2', 'fixed_fee' => '1.5'];
        $cases = [
            [['rates' => [$rate], 'currency' => 'EUR'], true, 'a priced set in a currency'],
            [['rates' => [$rate]], false, 'a priced set with no currency key'],
            [['rates' => [$rate], 'currency' => ''], false, 'a priced set with a blank currency'],
            [['rates' => [], 'currency' => 'EUR'], false, 'a currency but nothing priced'],
            [['rates' => [['percentage_fee' => '2']], 'currency' => 'EUR'], false, 'a rate row naming no term'],
            [['currency' => 'EUR'], false, 'no rates key at all'],
        ];

        foreach ($cases as $case) {
            list($body, $expected, $description) = $case;
            $gateway = self::termFeeGateway([], [['response' => ['code' => 200], 'body' => json_encode($body)]]);
            $result = WC_Twoinc_Payment_Terms::fetch_merchant_rates($gateway, [30], 'NO');
            TinyAssert::same($expected, !empty($result['success']), "rates answer accepted for $description");
            if (!$expected) {
                TinyAssert::same(false, isset($result['fees']), "no fees relayed for $description");
            }
        }
    }

    /**
     * The term the basket would be charged for decides whether the
     * payment method is offered. The gate quotes that term itself, so the
     * decision does not depend on another call site having quoted first.
     */
    private static function testGateWithholdsMethodWhenTheChargedTermCouldNotBePriced(): void
    {
        $two_terms = [
            'payment_terms_days' => [30, 60],
            'surcharge_type' => 'percentage',
            'surcharge_grid' => [30 => ['percentage' => 1.5], 60 => ['percentage' => 2.5]],
        ];
        $wrong_currency = ['response' => ['code' => 200], 'body' => json_encode(['buyer_fee_share' => '12.50', 'currency' => 'GBP'])];
        // A real stored zero rather than a blank row: percentage-only and
        // zero prices to nothing in every currency.
        $zero_grid = ['payment_terms_days' => [30], 'surcharge_type' => 'percentage', 'surcharge_grid' => [30 => ['percentage' => 0]]];
        $cap_only = ['payment_terms_days' => [30], 'surcharge_type' => 'percentage', 'surcharge_grid' => [30 => ['percentage' => 0, 'limit' => 50.0]]];
        $differential = ['payment_terms_days' => [30, 60], 'surcharge_type' => 'percentage', 'surcharge_differential' => '1', 'default_payment_term' => 30, 'surcharge_grid' => [30 => ['percentage' => 1.5], 60 => ['percentage' => 2.5]]];

        // options, charged term, a term quoted before the gate runs, queued
        // pricing answers, request context, basket, offered, description
        $cases = [
            [self::termFeeSettings(), 30, null, [new WP_Error('http_request_failed', 'timed out')], 'checkout', 'full', false, 'the pricing service could not be reached'],
            [self::termFeeSettings(), 30, null, [['response' => ['code' => 503], 'body' => '']], 'checkout', 'full', false, 'the pricing service answered a service error'],
            [self::termFeeSettings(), 30, null, [['response' => ['code' => 200], 'body' => 'not json']], 'checkout', 'full', false, 'the answer could not be read'],
            [self::termFeeSettings(), 30, null, [$wrong_currency], 'checkout', 'full', false, 'the quote came back in another currency'],
            [$two_terms, 30, 60, [new WP_Error(), self::termFeeOk('1.50')], 'checkout', 'full', true, 'a failed term the basket is not charged for'],
            [self::termFeeSettings(), 30, null, [self::termFeeOk('0.00')], 'checkout', 'full', true, 'the quote resolved to nothing to charge'],
            [['payment_terms_days' => [30], 'surcharge_type' => 'fixed_and_percentage', 'surcharge_grid' => [30 => ['fixed' => 0, 'percentage' => 0]]], 30, null, [], 'checkout', 'full', true, 'both components are configured at zero'],
            [$cap_only, 30, null, [], 'checkout', 'full', true, 'the term caps a percentage it does not have'],
            [$differential, 30, null, [], 'checkout', 'full', true, 'fee-difference mode prices the default term against itself'],
            [$zero_grid, 30, 30, [new WP_Error()], 'checkout', 'full', true, 'a quote was attempted for a term that prices to nothing'],
            [$zero_grid, 30, null, [], 'checkout', 'full', true, 'the term is configured to charge nothing'],
            [self::termFeeSettings(), 30, null, [], 'checkout', 'empty', true, 'the basket is empty'],
            [self::termFeeSettings(), 30, null, [], 'cart', 'full', true, 'the request is not the checkout page'],
        ];

        $key = WC_Twoinc_Brand::get('gateway_id');
        $session = WC()->session ?? null;
        $customer = WC()->customer ?? null;
        $cart = WC()->cart ?? null;
        try {
            foreach ($cases as $case) {
                list($options, $term, $prequoted, $responses, $context, $basket, $expected_offered, $description) = $case;
                WC_Twoinc_Payment_Terms::reset_fee_cache();
                // Each row is its own request AND its own cache window: a
                // quote left in the transient store would answer the next
                // row's identical request without an HTTP call.
                $GLOBALS['__twoinc_test_transients'] = [];
                $GLOBALS['__twoinc_test_logs'] = [];
                $GLOBALS['__twoinc_test_is_checkout'] = $context !== 'cart';
                $gateway = self::quoteGateway($options, $responses);
                WC()->session = new StubSession();
                WC_Twoinc_Buyer_State::set(WC_Twoinc_Buyer_State::TERM, $term);
                WC()->customer = new StubCustomer('NO');
                WC()->cart = new StubFeeCart();
                WC()->cart->empty = $basket === 'empty';

                if ($prequoted !== null) {
                    WC_Twoinc_Payment_Terms::fetch_term_fee($gateway, $prequoted, 100.0, 'NO');
                }

                $result = $gateway->apply_brand_availability_gate([$key => 'gw']);
                $outcome = $expected_offered ? 'offered' : 'withheld';
                TinyAssert::same($expected_offered, isset($result[$key]), "the method is $outcome when $description");
                if (count($responses) === 0) {
                    TinyAssert::same(0, $gateway->make_request_calls, "nothing is quoted when $description");
                }
            }
            // The charging path is held to the same rule: the cart-fee hook
            // must not spend a pricing call on a term that prices to nothing.
            WC_Twoinc_Payment_Terms::reset_fee_cache();
            $GLOBALS['__twoinc_test_transients'] = [];
            $gateway = self::quoteGateway($zero_grid, [new WP_Error()]);
            WC()->session = new StubSession();
            WC()->session->set('chosen_payment_method', $gateway->id);
            WC_Twoinc_Buyer_State::set(WC_Twoinc_Buyer_State::TERM, 30);
            self::withGatewayInstance($gateway, static function () {
                WC_Twoinc_Payment_Terms::apply_cart_fee(new StubFeeCart());
            });
            TinyAssert::same(0, $gateway->make_request_calls, 'the cart-fee hook must not quote a term that prices to nothing');
        } finally {
            unset($GLOBALS['__twoinc_test_is_checkout']);
            WC()->session = $session;
            WC()->customer = $customer;
            WC()->cart = $cart;
        }
    }

    /**
     * The chip payload carried a formatted zero for the buyer script
     * to show on any term whose quote did not resolve, which is a wrong figure
     * rather than a missing one.
     */
    private static function testTermFeeChipsCarryNoStandInZero(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_option($key, $empty_value = null)
            {
                $options = [
                    'surcharge_type' => 'percentage',
                    'payment_terms_days' => [30, 60],
                    'surcharge_grid' => [30 => ['percentage' => 2.0], 60 => ['percentage' => 3.0]],
                ];
                return $options[$key] ?? $empty_value ?? '';
            }

            public function get_merchant_available_terms(): array
            {
                return [30, 60];
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                // The 60-day term does not resolve; the 30-day one does.
                $days = (int) ($payload['order_terms']['duration_days'] ?? 0);
                return $days === 30
                    ? ['response' => ['code' => 200], 'body' => json_encode(['buyer_fee_share' => '9.00', 'currency' => 'EUR'])]
                    : new WP_Error('http_request_failed', 'timed out');
            }
        };

        self::withGatewayInstance($gateway, static function () {
            WC_Twoinc_Payment_Terms::reset_fee_cache();
            WC()->cart = new StubFeeCart();
            WC()->customer = new StubCustomer('NO');
            unset($GLOBALS['__twoinc_test_ajax_json']);
            WC_Twoinc_Payment_Terms::ajax_term_fees();
            $response = $GLOBALS['__twoinc_test_ajax_json'];
            TinyAssert::same(true, $response['success'], 'the chip payload is served');
            $payload = $response['data'];

            TinyAssert::same(false, array_key_exists('zero_fee_display', $payload), 'no stand-in zero ships to the chips');
            TinyAssert::same('9.00', $payload['fees'][30]['buyer_fee_share'], 'the priced term still carries its quote');
            TinyAssert::same(true, array_key_exists(60, $payload['fees']), 'the unresolved term is still listed');
            TinyAssert::same(null, $payload['fees'][60], 'the unresolved term carries no amount, not a zero');
            TinyAssert::same(false, isset($payload['fees'][60]['buyer_fee_share_display']), 'and no formatted amount either');
        });
    }

    private static function testBuyerFeeShareCapRoundingToZeroRelaysZeroCap(): void
    {
        // A CONFIGURED cap that rounds to 0.00 once converted is relayed AS
        // 0.00. It is NOT a failure and must never be dropped, withheld or
        // turned into "no cap": per the pricing API's contract a cap of
        // zero clamps the fee to zero, which is a different instruction
        // from an absent cap. The cap bounds the WHOLE fee line item, so
        // this zeroes any fixed surcharge alongside it too — reported at
        // info, never as a failure. Charging nothing is what a cap worth
        // nothing in this currency says. An earlier revision failed closed
        // here on the false premise that 0 read downstream as "uncapped"
        // (TWO-25269).
        $GLOBALS['__twoinc_test_currency'] = 'JPY';
        $gateway = self::fxGateway(null, [self::fxOk(['JPY' => 1000000.0])], [
            // Store currency EUR (default in these tests). The fixture
            // makes 1 JPY worth 1000000 EUR, i.e. an absurdly weak
            // EUR->JPY rate, so a 0.001 EUR cap rounds away entirely.
            'payment_terms_days' => [30],
            'surcharge_type' => 'fixed_and_percentage',
            'surcharge_grid' => [30 => ['percentage' => 1.5, 'limit' => 0.001]],
            'enable_api_logging' => 'yes',
        ]);
        $share = WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30);
        TinyAssert::true(is_array($share), 'a cap rounding to zero must still produce a fee block');
        TinyAssert::same(0.0, $share['cap'], 'the zero cap is relayed, not dropped');
        TinyAssert::same(1.5, $share['percentage']);
        TinyAssert::true($gateway->fx_requests > 0, 'the cross-currency conversion path must really have run');
        self::assertLogged('info', 'rounds to 0.00 in checkout currency JPY; the whole fee is capped at 0.00');
        // One line per call, and no second line beside it. (Not a
        // per-request latch: like the fixed->0.00 log next to it, this fires
        // once per term quoted, which is deliberate — a per-request latch is
        // the ERROR channel, and this is not a failure.)
        TinyAssert::same(1, count($GLOBALS['__twoinc_test_logs']), 'one info line per call, nothing beside it');
        foreach ($GLOBALS['__twoinc_test_logs'] as $entry) {
            TinyAssert::true(
                !in_array($entry['level'], ['error', 'warning'], true),
                'a zero cap is not a failure: nothing may be logged at error or warning'
            );
        }
    }

    private static function testBuyerFeeShareFixedRoundingToZeroChargesZero(): void
    {
        // A FIXED amount rounding to 0.00 is NOT a failure: a legitimately
        // tiny configured fee can be genuinely negligible in a stronger
        // currency, and 0.00 is arithmetically correct. Rejecting the
        // method because a merchant configured 0.001 would be a WRONG
        // rejection — so the quote proceeds at 0.00, logged at info, and
        // the method stays offered.
        $GLOBALS['__twoinc_test_currency'] = 'JPY';
        $gateway = self::fxGateway(null, [self::fxOk(['JPY' => 1000000.0])], [
            'payment_terms_days' => [30],
            'surcharge_type' => 'fixed',
            'surcharge_grid' => [30 => ['fixed' => 0.001]],
            'enable_api_logging' => 'yes',
        ]);
        $share = WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30);
        TinyAssert::true(is_array($share), 'a fixed amount rounding to zero must still produce a fee block');
        TinyAssert::same(0.0, $share['surcharge']);
        self::assertLogged('info', 'rounds to 0.00 in checkout currency JPY; charging 0.00');

        $result = $gateway->apply_brand_availability_gate(['woocommerce-gateway-tillit' => 'gw']);
        TinyAssert::same('gw', $result['woocommerce-gateway-tillit'], 'a zero-rounding fixed fee keeps the method');
    }

    /**
     * The surcharge/FX rounding notices above are diagnostic detail, not
     * failures, so — unlike the error/warning channel — they are gated by
     * "Enable debug logging" (TWO-25498: the toggle's scope reaches this
     * diagnostic path, not only API request/response bodies).
     */
    private static function testSurchargeFxDiagnosticLogsGatedByDebugLogging(): void
    {
        $cases = [
            ['fixed_and_percentage', ['percentage' => 1.5, 'limit' => 0.001], 'yes', true, 'cap rounding notice fires when debug logging is on'],
            ['fixed_and_percentage', ['percentage' => 1.5, 'limit' => 0.001], 'no', false, 'cap rounding notice is suppressed when debug logging is off'],
            ['fixed_and_percentage', ['percentage' => 1.5, 'limit' => 0.001], null, false, 'cap rounding notice is suppressed when debug logging is unset'],
            ['fixed', ['fixed' => 0.001], 'yes', true, 'fixed rounding notice fires when debug logging is on'],
            ['fixed', ['fixed' => 0.001], 'no', false, 'fixed rounding notice is suppressed when debug logging is off'],
        ];
        foreach ($cases as [$surcharge_type, $grid_row, $debug_logging, $expect_logged, $description]) {
            $GLOBALS['__twoinc_test_currency'] = 'JPY';
            $GLOBALS['__twoinc_test_logs'] = [];
            $options = [
                'payment_terms_days' => [30],
                'surcharge_type' => $surcharge_type,
                'surcharge_grid' => [30 => $grid_row],
            ];
            if ($debug_logging !== null) {
                $options['enable_api_logging'] = $debug_logging;
            }
            $gateway = self::fxGateway(null, [self::fxOk(['JPY' => 1000000.0])], $options);
            $share = WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30);
            TinyAssert::true(is_array($share), "$description — the fee block must still be produced regardless");

            $found = false;
            foreach ($GLOBALS['__twoinc_test_logs'] as $entry) {
                if (($entry['level'] ?? '') === 'info' && strpos($entry['message'] ?? '', 'rounds to 0.00') !== false) {
                    $found = true;
                }
            }
            TinyAssert::same($expect_logged, $found, $description);
        }
    }

    private static function testBuyerFeeShareAbsentCapChargesUncappedPercentage(): void
    {
        // THE regression pin for TWO-25269: "no cap defined" is a
        // completely legitimate configuration and must keep charging a
        // non-zero surcharge, uncapped, with the method offered. Absence is
        // not the same as a cap of 0: absence means uncapped, 0 clamps the
        // fee to zero, and neither is a failure. Cross-currency so the
        // conversion path really runs with $cap === null.
        $GLOBALS['__twoinc_test_currency'] = 'NOK';
        $gateway = self::fxGateway(null, [self::fxOk(self::FX_TABLE)], [
            'payment_terms_days' => [30],
            'surcharge_type' => 'fixed_and_percentage',
            'surcharge_grid' => [30 => ['fixed' => 2.5, 'percentage' => 1.5]],
        ]);
        $share = WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30);
        TinyAssert::true(is_array($share), 'an absent cap must not withhold the surcharge');
        TinyAssert::same(29.41, $share['surcharge'], 'fixed 2.50 EUR at 1/0.085 is 29.41 NOK');
        TinyAssert::same(1.5, $share['percentage']);
        TinyAssert::true(!isset($share['cap']), 'no cap configured means no cap key — the percentage is uncapped');
        TinyAssert::same(0, count($GLOBALS['__twoinc_test_logs']), 'an absent cap must not be logged as a failure');

        $result = $gateway->apply_brand_availability_gate(['woocommerce-gateway-tillit' => 'gw']);
        TinyAssert::same('gw', $result['woocommerce-gateway-tillit'], 'an absent cap must keep the method offered');
    }

    /**
     * TWO-25289. An is_numeric gate on the cap READ path would turn a
     * comma-formatted stored cap into an absent one — and absent means
     * UNCAPPED, so the failure direction would be an overcharge where the
     * pre-TWO-25289 code capped correctly.
     *
     * A comma decimal is the plugin's own accepted spelling: the save path
     * and the merchant-minimum validator both normalise it before they
     * validate, so "1,50" reaches the stored option from a hand edit, an
     * import, or an option written before that normalisation existed. It is
     * normalised on read too, not dropped.
     */
    private static function testStoredCommaDecimalCapIsNormalisedNotDropped(): void
    {
        $gateway = self::termsGateway([
            'surcharge_type' => 'percentage',
            'surcharge_grid' => [30 => ['percentage' => '3', 'limit' => '1,50']],
        ]);
        TinyAssert::same(
            ['percentage' => 3.0, 'surcharge_basis' => 'buyer_pays', 'cap' => 1.5],
            WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30),
            'a comma-decimal cap must cap at 1.50, not relay an uncapped percentage'
        );

        // A comma-spelled ZERO is still a zero cap, relayed verbatim — the
        // normalisation must not make absence and zero converge either way.
        $gateway = self::termsGateway([
            'surcharge_type' => 'percentage',
            'surcharge_grid' => [30 => ['percentage' => '3', 'limit' => '0,00']],
        ]);
        $share = WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30);
        TinyAssert::true(array_key_exists('cap', $share), 'a comma-spelled zero cap must still be a cap');
        TinyAssert::same(0.0, $share['cap']);

        // Genuinely non-numeric junk stays absent, and so does a negative —
        // normalising commas must not weaken either guard.
        foreach (['abc', '', '-10', '-1,5'] as $junk) {
            $gateway = self::termsGateway([
                'surcharge_type' => 'percentage',
                'surcharge_grid' => [30 => ['percentage' => '3', 'limit' => $junk]],
            ]);
            $share = WC_Twoinc_Payment_Terms::build_buyer_fee_share($gateway, 30);
            TinyAssert::same(
                false,
                array_key_exists('cap', $share),
                sprintf('a cap of "%s" must be absent, not relayed', $junk)
            );
        }
    }

    private static function testCartFeeSkippedOnQuoteCurrencyMismatch(): void
    {
        // The fee enters the basket at the pricing endpoint's output — a
        // response echoing a different currency than the cart's would land
        // as a raw number in the wrong money, so it is skipped.
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_option($key, $empty_value = null)
            {
                $options = [
                    'surcharge_type' => 'percentage',
                    'payment_terms_days' => [30],
                    'surcharge_grid' => [30 => ['percentage' => 2.0]],
                ];
                return $options[$key] ?? $empty_value ?? '';
            }

            public function get_merchant_available_terms(): array
            {
                return [30, 60];
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                return [
                    'response' => ['code' => 200],
                    'body' => json_encode(['buyer_fee_share' => '12.50', 'currency' => 'GBP']),
                ];
            }
        };
        self::withGatewayInstance($gateway, static function () use ($gateway) {
            WC_Twoinc_Payment_Terms::reset_fee_cache();
            WC()->session = new StubSession();
            WC()->session->set('chosen_payment_method', $gateway->id);
            WC()->customer = new StubCustomer('US');
            $cart = new StubFeeCart();
            WC_Twoinc_Payment_Terms::apply_cart_fee($cart);
            TinyAssert::same(0, count($cart->fees), 'a wrong-currency quote must not become a cart fee');
        });
    }

    private static function testMinimumDescriptionShowsConvertedFloorWhenRateAvailable(): void
    {
        // Display conversion: with a rate, the settings help text shows an
        // approximate store-currency floor (250 EUR / 0.085 = 2941.18 NOK);
        // without one it fails soft to the native-only wording.
        self::useTestbrand();
        $GLOBALS['__twoinc_test_store_currency'] = 'NOK';
        try {
            $gateway = self::fxGateway(self::EUR_250_NET, [self::fxOk(self::FX_TABLE)]);
            $description = $gateway->get_merchant_minimum_order_description();
            TinyAssert::true(strpos($description, 'approximately NOK 2,941.18') !== false, $description);

            $GLOBALS['__twoinc_test_options'] = [];
            $GLOBALS['__twoinc_test_transients'] = [];
            WC_Twoinc_FX::reset_request_cache();
            $gateway = self::fxGateway(self::EUR_250_NET, [new WP_Error()]);
            $description = $gateway->get_merchant_minimum_order_description();
            TinyAssert::true(strpos($description, 'cannot be checked') !== false, $description);
        } finally {
            unset($GLOBALS['__twoinc_test_store_currency']);
        }
    }

    /**
     * Scratch component dir containing a plugin main file, plus whichever
     * of the two provenance sources the caller asked for. Returns the dir.
     */
    private static function makeComponentDir(array $files): string
    {
        $dir = sys_get_temp_dir() . '/twoinc-prov-' . bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/main.php', "<?php\n");
        foreach ($files as $name => $contents) {
            file_put_contents($dir . '/' . $name, $contents);
        }
        return $dir;
    }

    private static function removeComponentDir(string $dir): void
    {
        foreach ((array) glob($dir . '/{,.}*', GLOB_BRACE) as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        if (is_dir($dir)) {
            rmdir($dir);
        }
    }

    private static function provenanceOf(string $dir, string $version): string
    {
        $method = new ReflectionMethod(WC_Twoinc::class, 'describe_component_provenance');
        $method->setAccessible(true);
        return $method->invoke(null, $dir . '/main.php', $version);
    }

    private static function clientVersion(): string
    {
        $method = new ReflectionMethod(WC_Twoinc::class, 'client_version');
        $method->setAccessible(true);
        return $method->invoke(null);
    }

    private static function testDeployedCommitGitlinkWinsOverSidecar(): void
    {
        // The gitlink reflects what is checked out RIGHT NOW; the sidecar is
        // frozen at the build that stamped it, so when both are present the
        // gitlink is authoritative (org-wide order, TWO-25196).
        $gitlink = 'gitdir: /var/sync/worktrees/' . str_repeat('a', 40) . "\n";
        $dir = self::makeComponentDir([
            '.two-deployed-commit' => "deadbee\n",
            '.git' => $gitlink,
        ]);
        try {
            $described = self::provenanceOf($dir, '2.23.9');
            TinyAssert::true(strpos($described, '2.23.9 (aaaaaaaaaaaa,') === 0, $described);
        } finally {
            self::removeComponentDir($dir);
        }
    }

    private static function testGarbageOrEmptySidecarFallsThroughToGitlink(): void
    {
        // An empty or non-hex sidecar must not win, and must not suppress
        // the gitlink that git-synced shops still rely on.
        $sha = str_repeat('b', 40);
        $gitlink = 'gitdir: /var/sync/worktrees/' . $sha . "\n";
        foreach (["\n", '   ', 'not-a-sha', 'abc', str_repeat('f', 41)] as $junk) {
            $dir = self::makeComponentDir([
                '.two-deployed-commit' => $junk,
                '.git' => $gitlink,
            ]);
            try {
                $described = self::provenanceOf($dir, '2.23.9');
                TinyAssert::true(strpos($described, '2.23.9 (bbbbbbbbbbbb,') === 0, $described);
            } finally {
                self::removeComponentDir($dir);
            }
        }
    }

    private static function testGarbageOrEmptyGitlinkFallsThroughToSidecar(): void
    {
        // Mirror of the above now that the gitlink is first: a `.git` file
        // that carries no usable SHA (submodule pointer, plain gitdir, too
        // few hex chars) must fall through to the sidecar, not to null.
        $pointers = [
            "\n",
            '   ',
            'gitdir: ../.git/modules/twoinc',
            'gitdir: /var/sync/worktrees/abcdef',
            'gitdir: /var/sync/worktrees/' . str_repeat('f', 41),
            'ref: refs/heads/staging',
        ];
        foreach ($pointers as $pointer) {
            $dir = self::makeComponentDir([
                '.two-deployed-commit' => "deadbee\n",
                '.git' => $pointer,
            ]);
            try {
                $described = self::provenanceOf($dir, '2.23.9');
                TinyAssert::true(strpos($described, '2.23.9 (deadbee,') === 0, $described);
            } finally {
                self::removeComponentDir($dir);
            }
        }
    }

    private static function testNoProvenanceSourcesYieldsBareVersion(): void
    {
        $dir = self::makeComponentDir([]);
        try {
            TinyAssert::same('2.23.9', self::provenanceOf($dir, '2.23.9'));
        } finally {
            self::removeComponentDir($dir);
        }
    }

    private static function testClientVersionNeverEmitsTrailingPlus(): void
    {
        // No sidecar and no gitlink SHA in the checkout: client_v is the
        // bare version, never "2.23.9+".
        $GLOBALS['__twoinc_test_plugin_version'] = '2.23.9';
        try {
            $value = self::clientVersion();
            TinyAssert::same('2.23.9', $value);
            TinyAssert::true(substr($value, -1) !== '+', $value);
        } finally {
            unset($GLOBALS['__twoinc_test_plugin_version']);
        }
    }

    private static function testClientVersionSuffixesShortShaWhenStamped(): void
    {
        // With the release stamp present, client_v carries the 7-char SHA.
        $stamp = WC_TWOINC_PLUGIN_PATH . '.two-deployed-commit';
        $preexisting = is_file($stamp) ? file_get_contents($stamp) : null;
        $GLOBALS['__twoinc_test_plugin_version'] = '2.23.9';
        file_put_contents($stamp, "1a2b3c4\n");
        try {
            TinyAssert::same('2.23.9+1a2b3c4', self::clientVersion());
        } finally {
            unset($GLOBALS['__twoinc_test_plugin_version']);
            if ($preexisting === null) {
                unlink($stamp);
            } else {
                file_put_contents($stamp, $preexisting);
            }
        }
    }

    private static function testClientVersionIsQueryEncodedAsPlus(): void
    {
        // make_request builds its query with http_build_query, which
        // percent-encodes '+' as %2B. A literal '+' would decode to a
        // space server-side, so this encoding is load-bearing.
        TinyAssert::same(
            'client_v=2.23.9%2B1a2b3c4',
            http_build_query(['client_v' => '2.23.9+1a2b3c4'])
        );
    }

    /**
     * Brand file declaring a tagline, so the tagline block renders. Uses an
     * inline filter rather than the shared testbrand fixture, which other
     * specs assert against.
     */
    private static function useTaglineBrand(): void
    {
        add_filter('twoinc_brand_file', static function ($file) {
            return __DIR__ . '/fixtures/taglinebrand.php';
        });
    }

    /**
     * The payment box must order the brand tagline above the term
     * chips, and the chips above the sole-trader note slot, matching the
     * Magento Luma renderer. Pinned because the whole box is one
     * concatenated string, so ordering is a silent, easy regression.
     *
     * The sole-trader MODE chips themselves are not part of this box at all
     * (TWO-40) — they render inside the company-search dropdown.
     * `twoinc-sole-trader-note-slot` here only ever holds the
     * signup-prompt note and in-flight error.
     */
    /**
     * The chip radiogroup takes its accessible name from the heading above it,
     * and that heading is not a `label`: a `label` names exactly one form
     * control, and this one names a group.
     */
    private static function testTermChipGroupIsNamedByANonLabelHeading(): void
    {
        $html = self::gateway()->build_payment_description();

        TinyAssert::true(
            strpos($html, '<span class="twoinc-term-chips-heading hidden" id="twoinc-term-chips-heading">') !== false,
            'the chip heading must be a span carrying the id the group points at'
        );
        TinyAssert::true(
            strpos($html, 'class="twoinc-term-chips hidden" role="radiogroup" aria-labelledby="twoinc-term-chips-heading"') !== false,
            'the chip radiogroup must be named by the heading'
        );
        TinyAssert::true(
            strpos($html, 'twoinc-term-chips-heading') !== false
                && strpos($html, '<label class="twoinc-term-chips-heading') === false,
            'the chip heading must not be a label element'
        );
    }

    /**
     * Given the consent block both checkouts emit; When it is built; Then it
     * carries the checkbox, the brand's terms link and the refusal.
     *
     * Deliberately NOT asserted against the gateway description: WooCommerce
     * runs that through wp_kses_post(), which drops the checkbox.
     */
    private static function testTermsConsentRendersInTheGatewayDescription(): void
    {
        $gateway = self::gateway();
        $html = $gateway->get_terms_consent_html();

        $cases = [
            ['name="twoinc_terms_accepted"', 'the consent carrier the server reads'],
            ['type="checkbox"', 'consent is a checkbox, not free text'],
            ['aria-labelledby="twoinc-terms-text"', 'the box is named by the sentence, not wrapped in a label'],
            ['href="' . $gateway->get_terms_page_url() . '"', 'the terms link'],
            ['>payment terms</a>', 'the link text'],
            ['I accept the', 'the consent sentence'],
            ['You must accept payment terms to place order.', 'the refusal the gate states'],
        ];

        foreach ($cases as [$needle, $description]) {
            TinyAssert::true(strpos($html, $needle) !== false, $description . ' is missing');
        }

        // No HTML5 `required`: core hides an unselected method's payment box,
        // and a required control inside it blocks the form unfocusably.
        TinyAssert::true(
            strpos($html, 'name="twoinc_terms_accepted" value="1" required') === false,
            'the consent box must not carry an HTML5 required attribute'
        );
    }

    /**
     * The brand descriptor is the whole configuration surface: it holds the
     * link and the copy, and its absence is the off switch.
     */
    private static function testTermsConsentIsDrivenByTheBrandDescriptor(): void
    {
        // [brand fixture or null for Two, expected URL, copy the tile must
        // carry, whether a consent renders at all, description].
        $cases = [
            [null, 'https://checkout.sandbox.two.inc/terms', 'I accept the', true, 'the Two brand resolves its path against the checkout host (fresh install: sandbox)'],
            ['absolutetermsbrand', 'https://absolutetermsbrand.example/legal/terms', 'I agree to', true, "an absolute brand URL is taken verbatim, with the brand's own sentence"],
            ['notermsbrand', '', '', false, 'a brand declaring no terms page renders no consent'],
        ];

        foreach ($cases as [$fixture, $expected_url, $expected_copy, $renders, $description]) {
            self::reset();
            $GLOBALS['test_home_url'] = 'https://shop.merchant.example';
            if ($fixture !== null) {
                add_filter('twoinc_brand_file', static function () use ($fixture) {
                    return __DIR__ . '/fixtures/' . $fixture . '.php';
                });
            }

            $gateway = self::gateway();
            TinyAssert::same($expected_url, $gateway->get_terms_page_url(), $description . ': wrong URL');

            $html = $gateway->get_terms_consent_html();
            TinyAssert::same(
                $renders,
                strpos($html, 'name="twoinc_terms_accepted"') !== false,
                $description . ': wrong render decision'
            );
            if ($renders) {
                TinyAssert::true(strpos($html, $expected_copy) !== false, $description . ': wrong copy');
            }
        }
    }

    /**
     * Given WooCommerce sanitizes a gateway description with wp_kses_post()
     * and then runs `woocommerce_gateway_description` on the result; When the
     * classic tile is assembled; Then the consent survives with its checkbox.
     *
     * The consent must never be built into the description string itself:
     * wp_kses_post() drops `<input>`, leaving a sentence the buyer cannot tick
     * while process_payment() refuses every order. The unit harness
     * stubs wp_kses_post() as a passthrough, so this models core's strip.
     */
    private static function testTermsConsentReachesTheTileAfterTheDescriptionIsSanitized(): void
    {
        $gateway = self::gateway();

        TinyAssert::true(
            strpos($gateway->build_payment_description(), 'twoinc_terms_accepted') === false,
            'the consent must not be part of the kses-filtered description'
        );

        // What core does to the description before the filter runs.
        $sanitized = preg_replace('/<input\b[^>]*>/', '', $gateway->description);
        $rendered = apply_filters('woocommerce_gateway_description', $sanitized, $gateway->id);

        foreach (
            [
                ['name="twoinc_terms_accepted"', 'the consent carrier the server reads'],
                ['type="checkbox"', 'a tickable checkbox, not a sentence kses left behind'],
            ] as [$needle, $description]
        ) {
            TinyAssert::true(
                strpos($rendered, $needle) !== false,
                'the classic tile is missing ' . $description
            );
        }

        TinyAssert::same(
            $sanitized,
            apply_filters('woocommerce_gateway_description', $sanitized, 'some-other-gateway'),
            'the consent must not be appended to another gateway\'s description'
        );
    }

    /**
     * An overlay still rendering its own consent suppresses the base one, so a
     * staged rollout never shows two checkboxes.
     */
    private static function testOverlayCanSuppressTheBaseTermsConsent(): void
    {
        add_filter('twoinc_render_terms_consent', static function () {
            return false;
        });

        TinyAssert::true(
            strpos(self::gateway()->get_terms_consent_html(), 'twoinc-terms-consent') === false,
            'the base consent must be suppressible by an overlay'
        );
    }

    /** A brand with no terms page must not be refused a payment for a consent it never asked for. */
    private static function testTermsGateIsSilentForABrandWithNoTermsPage(): void
    {
        add_filter('twoinc_brand_file', static function () {
            return __DIR__ . '/fixtures/notermsbrand.php';
        });

        $order = new class extends StubOrder {
            public function update_meta_data($key, $value)
            {
            }
            public function save()
            {
            }
            public function set_billing_country($value)
            {
            }
            public function set_billing_company($value)
            {
            }
            public function set_billing_phone($value)
            {
            }
        };
        $order->payment_method = WC_Twoinc_Brand::get('gateway_id');
        $GLOBALS['__twoinc_test_wc_orders'] = [42 => $order];
        $GLOBALS['__twoinc_test_notices'] = [];
        WC()->session = new StubSession();
        $_POST = ['company_id' => ''];

        $gateway = self::buyerCountryGateway(null);
        $result = $gateway->process_payment(42);
        $_POST = [];

        // The company guard, which sits after the consent one: proof the
        // consent gate let the request through rather than refusing first.
        TinyAssert::true(
            strpos($result['message'] ?? '', 'select your company') !== false,
            'a brand with no terms page must not be refused for consent, got: ' . ($result['message'] ?? '')
        );
    }

    /** Every locale the plugin ships a translation for carries the consent copy. */
    private static function testTermsConsentCopyIsTranslatedInEveryLocale(): void
    {
        $languages = dirname(__DIR__, 2) . '/languages/';
        $cases = [
            [
                'payment terms',
                [
                    'es_ES' => 'condiciones de pago',
                    'nb_NO' => 'betalingsvilkår',
                    'nl_NL' => 'betaalvoorwaarden',
                    'sv_SE' => 'betalningsvillkor',
                ],
                'the terms link text',
            ],
            [
                'You must accept %s to place order.',
                [
                    'es_ES' => 'Debe aceptar %s para realizar el pedido.',
                    'nb_NO' => 'Du må akseptere %s for å legge inn bestillingen.',
                    'nl_NL' => 'U moet %s accepteren om de bestelling te plaatsen.',
                    'sv_SE' => 'Du måste acceptera %s för att göra en beställning.',
                ],
                'the refusal sentence',
            ],
            [
                'I accept the %1$s and authorize %2$s to process my data automatically.',
                [
                    'es_ES' => 'Acepto las %1$s y autorizo a %2$s a tratar mis datos automáticamente.',
                    'nb_NO' => 'Jeg aksepterer %1$s og gir %2$s tillatelse til å behandle mine data automatisk.',
                    'nl_NL' => 'Ik accepteer de %1$s en geef toestemming aan %2$s voor automatische verwerking van mijn gegevens.',
                    'sv_SE' => 'Jag accepterar %1$s och ger %2$s tillstånd att behandla mina uppgifter automatiskt.',
                ],
                'the consent sentence',
            ],
        ];

        foreach ($cases as [$msgid, $translations, $description]) {
            foreach ($translations as $locale => $expected) {
                $po = file_get_contents($languages . 'twoinc-payment-gateway-' . $locale . '.po');
                TinyAssert::true(
                    strpos($po, 'msgid "' . str_replace('"', '\\"', $msgid) . '"' . "\nmsgstr \"" . $expected . '"') !== false,
                    $description . ' is untranslated in ' . $locale
                );
            }
        }
    }

    private static function testPaymentBoxOrdersTaglineChipsThenSoleTrader(): void
    {
        self::useTaglineBrand();
        $html = self::gateway()->build_payment_description();

        $tagline = strpos($html, 'twoinc-payment-subtitle');
        $chips = strpos($html, 'twoinc-term-chips');
        $sole_trader = strpos($html, 'twoinc-sole-trader-note-slot');

        TinyAssert::true($tagline !== false, 'tagline block missing');
        TinyAssert::true($chips !== false, 'chips container missing');
        TinyAssert::true($sole_trader !== false, 'sole-trader note slot missing');

        TinyAssert::true($tagline < $chips, 'tagline must precede the chips');
        TinyAssert::true($chips < $sole_trader, 'chips must precede the sole-trader note slot');
    }

    /**
     * WooCommerce core prints get_icon() inside the method's <label for>,
     * where an interactive control is invalid markup and joins the radio's
     * accessible name. The override renders the control between </label>
     * and the .payment_box instead - in neither.
     */
    private static function testAboutControlRendersBetweenTheLabelAndThePaymentBox(): void
    {
        $gateway = self::aboutGateway();
        $html = self::renderPaymentMethodTemplate($gateway);

        $label_end = strpos($html, '</label>');
        $control = strpos($html, 'class="abt-twoinc"');
        $box = strpos($html, 'class="payment_box');

        TinyAssert::true($label_end !== false, 'the label must still be rendered');
        TinyAssert::true($control !== false, 'the about control must be rendered');
        TinyAssert::true($box !== false, 'the payment box must still be rendered');

        TinyAssert::true($label_end < $control, 'the control must follow the closing label');
        TinyAssert::true($control < $box, 'the control must precede the payment box');

        TinyAssert::true(strpos($gateway->get_icon(), 'abt-twoinc') === false, 'the gateway icon, which core prints inside the label, must carry no about control');
        TinyAssert::true(strpos($gateway->build_payment_description(), 'abt-twoinc') === false, 'the payment box must carry no about control');
    }

    /**
     * The override replaces one shared template, so it has to leave every
     * other gateway's markup exactly as core emits it, and leave a theme's
     * own copy alone.
     */
    private static function testPaymentMethodTemplateOverrideIsScopedToThisGateway(): void
    {
        $other = new class () {
            public $id = 'cheque';

            public $chosen = false;

            public $order_button_text = 'Place order';

            public function get_title()
            {
                return 'Cheque';
            }

            public function get_icon()
            {
                return '';
            }

            public function get_description()
            {
                return 'Pay by cheque.';
            }

            public function has_fields()
            {
                return false;
            }

            public function payment_fields()
            {
                echo 'Pay by cheque.';
            }
        };

        TinyAssert::true(strpos(self::renderPaymentMethodTemplate($other), 'abt-twoinc') === false, 'a gateway with no about control must render core markup untouched');

        $core = dirname(WC_PLUGIN_FILE) . '/templates/checkout/payment-method.php';
        $ours = WC_TWOINC_PLUGIN_PATH . 'templates/checkout/payment-method.php';
        $theme = '/srv/themes/storefront/woocommerce/checkout/payment-method.php';

        $rows = [
            [$core, 'checkout/payment-method.php', $ours, 'core\'s own copy is replaced'],
            [$theme, 'checkout/payment-method.php', $theme, 'a theme override wins'],
            [$core, 'checkout/form-checkout.php', $core, 'every other template is untouched'],
        ];
        foreach ($rows as [$located, $name, $expected, $description]) {
            TinyAssert::same($expected, WC_Twoinc::locate_payment_method_template($located, $name), $description);
        }
    }

    /**
     * Markup contract of the icon: it IS the link, so the tooltip it
     * describes holds no anchor of its own.
     */
    private static function testAboutIconIsAnAnchorWrappedIcon(): void
    {
        $html = self::aboutGateway()->get_about_block_html();

        $rows = [
            ['href="https://www.two.inc/what-is-two"', 'the icon carries the brand about URL'],
            ['target="_blank"', 'it leaves checkout in a new tab'],
            ['rel="noopener"', 'the new tab gets no handle on the checkout window'],
            ['aria-label="What is Two?"', 'the icon-only link is named for assistive tech'],
            ['aria-describedby="abt-twoinc-text-woocommerce-gateway-tillit"', 'the link points at the tooltip body'],
            ['<img alt="" src="https://shop.example/wp-content/plugins/tillit-payment-gateway/assets/images/question.svg" />', 'the image is decorative and server-resolved'],
            ['role="tooltip"', 'the body declares what it is'],
            ['aria-hidden="true"', 'the body is out of document flow, so its prose is read only as the link description'],
            ['id="abt-twoinc-text-woocommerce-gateway-tillit"', 'the body carries the id the link points at'],
            ['<p><strong>Buy now, receive your goods, pay your invoice later.</strong></p>', 'the emphasised line is a strong, as it is on the other platforms'],
            ['<p>Click to find out more</p>', 'the closing line is plain text'],
        ];
        foreach ($rows as [$needle, $description]) {
            TinyAssert::true(strpos($html, $needle) !== false, $description);
        }

        TinyAssert::true(strpos($html, 'tabindex') === false, 'the anchor is natively focusable');

        $tooltip = substr($html, (int) strpos($html, '<div class="abt-twoinc-text"'));
        TinyAssert::true(strpos($tooltip, '<a ') === false, 'the tooltip must hold no second link');
    }

    /**
     * A brand with no about page, a brand whose about page is not http(s),
     * and a merchant who turned the control off all render nothing at all -
     * never a bare icon, never an empty href.
     */
    private static function testAboutControlIsWithheldWholeOrNotAtAll(): void
    {
        $rows = [
            ['noabouturlbrand', 'yes', 'a brand with no about page renders no icon'],
            ['scriptabouturlbrand', 'yes', 'a non-http(s) about page renders no icon'],
            ['two', 'no', 'the merchant toggle removes the whole control'],
        ];
        foreach ($rows as [$brand, $toggle, $description]) {
            self::reset();
            if ($brand !== 'two') {
                add_filter('twoinc_brand_file', static function () use ($brand) {
                    return __DIR__ . '/fixtures/' . $brand . '.php';
                });
            }
            $html = self::aboutGateway($toggle)->get_about_block_html();

            TinyAssert::true(strpos($html, 'abt-twoinc') === false, $description);
            TinyAssert::true(strpos($html, 'href') === false, $description . ', so no href at all');
        }
    }

    /**
     * The brand product name reaches the tooltip body as text, the same way
     * it already reaches the icon's aria-label.
     */
    private static function testAboutTooltipEscapesTheBrandProductName(): void
    {
        self::reset();
        add_filter('twoinc_brand_file', static function () {
            return __DIR__ . '/fixtures/markupproductnamebrand.php';
        });

        $html = self::aboutGateway()->get_about_block_html();

        TinyAssert::true(
            strpos($html, '&lt;b&gt;Acme&lt;/b&gt; &amp; Pay is a payment solution') !== false,
            'the tooltip body must carry the product name escaped'
        );
        TinyAssert::true(
            strpos($html, '<b>Acme</b>') === false,
            'no brand markup may survive into the tooltip body'
        );
    }

    /**
     * A theme shipping its own checkout/payment-method.php wins the locate
     * race and renders no about control at all, so the gateway description
     * carries it instead. The description renders inside .payment_box, which
     * core hides until the method is chosen, so on those themes the control
     * degrades to an icon at the foot of a collapsed box.
     */
    private static function testAboutControlFallsBackIntoTheHiddenPaymentBoxWhenATemplateOverrideWins(): void
    {
        add_filter('woocommerce_locate_template', ['WC_Twoinc', 'locate_payment_method_template'], 10, 2);
        $gateway = self::aboutGateway();
        $core = dirname(WC_PLUGIN_FILE) . '/templates/checkout/payment-method.php';
        $theme = '/srv/themes/storefront/woocommerce/checkout/payment-method.php';

        $rows = [
            [$core, false, 'this plugin\'s own template renders the control, so the description must not repeat it'],
            [$theme, true, 'a theme override renders none, so the description carries it'],
        ];
        foreach ($rows as [$located, $expected, $description]) {
            $GLOBALS['__twoinc_test_located_template'] = $located;
            $html = $gateway->append_about_block_to_description('<p>box</p>', $gateway->id);

            TinyAssert::same($expected, strpos($html, 'class="abt-twoinc"') !== false, $description);
            TinyAssert::true(strpos($html, '<p>box</p>') !== false, $description . ', with the description itself intact');
        }

        TinyAssert::same(
            '<p>box</p>',
            $gateway->append_about_block_to_description('<p>box</p>', 'cheque'),
            'no other gateway\'s description is touched'
        );
    }

    /**
     * WooCommerce's own "outdated templates" report scans the active theme
     * only, so nothing upstream notices this filter-based copy going stale.
     * The core release it was taken from and the md5 of everything outside
     * the TWOINC markers are pinned here instead; the e2e legs set
     * WC_CORE_TEMPLATE_PATH and diff against the real installed core, which
     * is what catches an upgrade that moves the template.
     */
    private static function testPaymentMethodTemplateIsStillCoreVerbatim(): void
    {
        $copy = (string) file_get_contents(WC_TWOINC_PLUGIN_PATH . 'templates/checkout/payment-method.php');
        $verbatim = self::withoutTwoincAdditions($copy);

        TinyAssert::true(strpos($copy, ' * @version     3.5.0') !== false, 'the copy must still declare the core template version it was taken from');
        TinyAssert::same('6ec50712413ce4050c37791f6e746512', md5($verbatim), 'everything outside the TWOINC markers must still be WooCommerce 9.9.5 core byte for byte');

        // Comments are left out: a core release that only rewords its phpcs
        // annotations (WooCommerce 11.2.0) changes nothing the template renders.
        $core = (string) getenv('WC_CORE_TEMPLATE_PATH');
        if ($core !== '' && is_readable($core)) {
            TinyAssert::same(self::withoutPhpComments((string) file_get_contents($core)), self::withoutPhpComments($verbatim), 'the installed WooCommerce moved this template - re-diff the copy and repin');
        }
    }

    /** TWO-26215: the installed-core comparison ignores PHP comments and nothing else. */
    private static function testTemplatePinIgnoresOnlyPhpComments(): void
    {
        $pinned = "<li class=\"m\">\n\t<?php echo \$t; /* phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped */ ?>\n</li>\n";
        $cases = [
            [str_replace('WordPress.XSS', 'WordPress.Security', $pinned), true, 'reworded phpcs comment (WooCommerce 11.2.0)'],
            [str_replace('/* phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped */', '', $pinned), true, 'comment removed'],
            [str_replace('class="m"', 'class="n"', $pinned), false, 'markup changed'],
            [str_replace('$t', '$u', $pinned), false, 'PHP code changed'],
            [$pinned, true, 'identical'],
            [$pinned . "<!-- html comment -->\n", false, 'HTML comment is output, not a PHP comment'],
        ];
        foreach ($cases as [$core, $same, $description]) {
            TinyAssert::same($same, self::withoutPhpComments($core) === self::withoutPhpComments($pinned), $description);
        }
    }

    /** PHP source with its comments removed; markup outside PHP tags is kept. */
    private static function withoutPhpComments(string $source): string
    {
        $kept = '';
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $kept .= is_array($token) ? $token[1] : $token;
        }

        return $kept;
    }

    /** The copy with every TWOINC-marked region removed, leaving core's own text. */
    private static function withoutTwoincAdditions(string $copy): string
    {
        $kept = [];
        $inside = false;
        foreach (explode("\n", $copy) as $line) {
            if (!$inside && strpos($line, 'TWOINC ADDITION') !== false) {
                $inside = true;
            }
            if ($inside) {
                $inside = strpos($line, 'END TWOINC ADDITION') === false;
                continue;
            }
            $kept[] = $line;
        }

        return implode("\n", $kept);
    }

    /** The rendered override, for the gateway handed to it. */
    private static function renderPaymentMethodTemplate($gateway): string
    {
        ob_start();
        include WC_TWOINC_PLUGIN_PATH . 'templates/checkout/payment-method.php';

        return (string) ob_get_clean();
    }

    /** Gateway with the about control's merchant toggle resolved, bypassing init_form_fields. */
    private static function aboutGateway(string $show_abt_link = 'yes'): WC_Twoinc
    {
        $gateway = self::gateway();
        $gateway->settings['show_abt_link'] = $show_abt_link;
        // The stubbed constructor leaves the description empty, so the payment
        // box the template tests assert on needs the other half of its guard.
        $gateway->has_fields = true;

        return $gateway;
    }

    /**
     * The company-search-tile-location slot renders between the sole-trader
     * note slot and the intent message (TWO-25326), superseding the standalone
     * company-tile-label this ticket originally shipped in
     * woocommerce-plugin PR #431.
     *
     * Position is asserted, not just presence: the requirement names the
     * sole-trader note slot and the intent message as its two anchors, and
     * the whole box is one concatenated sprintf, so an edit that moves the
     * slot is a silent regression exactly like the ordering test above
     * guards against.
     *
     * Empty and hidden on render regardless of the `enable_company_search`
     * setting — twoinc.js's syncCompanySearchTileLocation() is what moves the
     * real company-search fields into it and unhides it, client-side, and
     * this markup does not know the setting's value at all (it is read from
     * `window.twoinc.company_search_location`, not baked into this HTML).
     */
    private static function testPaymentBoxRendersCompanySearchTileSlotBetweenSoleTraderAndIntentMessage(): void
    {
        self::useTaglineBrand();
        $html = self::gateway()->build_payment_description();

        $sole_trader = strpos($html, 'twoinc-sole-trader-note-slot');
        $slot = strpos($html, 'twoinc-company-search-tile-slot');
        $intent = strpos($html, 'twoinc-pay-box');

        TinyAssert::true($sole_trader !== false, 'sole-trader note slot missing');
        TinyAssert::true($slot !== false, 'company-search tile slot missing');
        TinyAssert::true($intent !== false, 'intent/notice pay box missing');

        TinyAssert::true($sole_trader < $slot, 'sole-trader note slot must precede the tile slot');
        TinyAssert::true($slot < $intent, 'tile slot must precede the intent message');

        TinyAssert::true(
            strpos($html, '<div class="twoinc-company-search-tile-slot hidden"></div>') !== false,
            'the tile slot must ship empty and hidden'
        );

        // The standalone tile label woocommerce-plugin PR #431 shipped is
        // gone outright, not just replaced in this position.
        TinyAssert::true(
            strpos($html, 'twoinc-company-tile-label') === false,
            'the superseded standalone company tile label must not be emitted'
        );
    }

    /**
     * TWO-25326. The short-lived standalone `company_search_location` admin
     * setting from woocommerce-plugin PR #436 is gone; the SAME location
     * decision is now derived
     * from the pre-existing `enable_company_search` checkbox by
     * WC_Twoinc_Checkout::derive_company_search_location(). Flip both
     * directions directly against that pure function — no gateway, no WP/WC
     * stubs needed — so a mutation that inverts or drops the branch fails here
     * rather than only in the JS suite (which drives
     * `window.twoinc.company_search_location` directly and so cannot see this
     * PHP-side derivation at all).
     */
    private static function testCompanySearchLocationDerivedFromEnableCompanySearchBothDirections(): void
    {
        $derive = new ReflectionMethod(WC_Twoinc_Checkout::class, 'derive_company_search_location');
        $derive->setAccessible(true);

        TinyAssert::same(
            'address_area',
            $derive->invoke(null, 'yes'),
            'checkbox checked ("yes") must render in the address area'
        );
        TinyAssert::same(
            'payment_tile',
            $derive->invoke(null, 'no'),
            'checkbox unchecked ("no") must relocate into the payment tile, not disappear'
        );
    }

    /**
     * derive_company_search_location() is handed whatever
     * get_enable_company_search() returns, and a stored '' (WooCommerce's
     * WC_Settings_API::get_option empty-string convention) or a null from a
     * caller that never loaded settings is not "yes" — both must land on the
     * safe side: relocated into the payment tile, never silently missing from
     * the checkout entirely.
     */
    private static function testCompanySearchLocationFallsBackToPaymentTileOnNullOrEmpty(): void
    {
        $derive = new ReflectionMethod(WC_Twoinc_Checkout::class, 'derive_company_search_location');
        $derive->setAccessible(true);

        TinyAssert::same('payment_tile', $derive->invoke(null, null));
        TinyAssert::same('payment_tile', $derive->invoke(null, ''));
    }

    /**
     * `company_search_location` lived for less than a day before TWO-25326
     * deleted the admin field and its getter — any merchant
     * who touched it during that window has the key sitting inert in their settings
     * row. `drop_removed_settings()` (same mechanism as `enable_sole_trader`,
     * TWO-25163) must clean it up on an upgraded install, mirroring
     * `testSoleTraderHasNoMerchantToggleSetting` above.
     */
    private static function testCompanySearchLocationSettingDroppedFromUpgradedInstalls(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }
        };
        $gateway->init_form_fields();
        TinyAssert::same(false, array_key_exists('company_search_location', $gateway->form_fields));

        $key = $gateway->get_option_key();
        $drop = new ReflectionMethod(WC_Twoinc::class, 'drop_removed_settings');
        $drop->setAccessible(true);

        $GLOBALS['__twoinc_test_options'][$key] = ['company_search_location' => 'payment_tile', 'api_key' => 'keep-me'];
        $gateway->init_settings();
        $drop->invoke($gateway);
        TinyAssert::same(['api_key' => 'keep-me'], $GLOBALS['__twoinc_test_options'][$key]);
    }

    /**
     * The admin screen withdraws and unticks "Autofill company
     * address" while "Enable company search in address entry" is off, so the
     * effective getter has to agree — a `yes` saved before company search was
     * switched off must not keep autofilling until the merchant next saves.
     */
    private static function testAddressLookupIsOffWhereverCompanySearchIsOff(): void
    {
        $cases = [
            ['yes', 'yes', 'yes', 'company search on, autofill on'],
            ['yes', 'no', 'no', 'company search on, autofill off'],
            ['no', 'yes', 'no', 'company search off overrides a stored yes'],
            ['no', 'no', 'no', 'company search off, autofill off'],
            [null, 'yes', 'yes', 'company search absent takes the field default, which is on'],
            ['', 'yes', 'no', 'company search empty reads as off'],
        ];

        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }
        };
        // Through init_form_fields(), so `enable_company_search`'s own
        // 'default' => 'yes' is in play exactly as it is in production.
        $gateway->init_form_fields();
        $key = $gateway->get_option_key();

        $bootstrap = new ReflectionMethod(WC_Twoinc_Checkout::class, 'prepare_twoinc_object');
        $bootstrap->setAccessible(true);

        foreach ($cases as [$search, $lookup, $expected, $description]) {
            $settings = ['enable_address_lookup' => $lookup];
            // An absent key, not a null one: the field's own default is what
            // WC_Settings_API substitutes, and that is the case under test.
            if ($search !== null) {
                $settings['enable_company_search'] = $search;
            }
            $GLOBALS['__twoinc_test_options'][$key] = $settings;
            $gateway->init_settings();
            TinyAssert::same($expected, $gateway->get_enable_address_lookup(), $description);
            // The bootstrap is what reaches the browser, so the effective
            // getter has to be what the checkout localizes.
            $params = $bootstrap->invoke(new WC_Twoinc_Checkout($gateway), []);
            TinyAssert::same($expected, $params['enable_address_lookup'], $description . ' (bootstrap)');
        }

        // A legacy install stores only `enable_company_name`. The migration
        // rewrites the row, so the rendered checkbox and every getter read
        // one value — a read-time fallback left them disagreeing, with the
        // current key's own 'default' => 'yes' rendering the box ticked.
        $migrate = new ReflectionMethod(WC_Twoinc::class, 'migrate_legacy_company_search_key');
        $migrate->setAccessible(true);
        $legacyCases = [
            ['no', 'no', 'legacy company search off gates autofill off'],
            ['yes', 'yes', 'legacy company search on leaves autofill on'],
        ];
        foreach ($legacyCases as [$legacy, $expected, $description]) {
            $GLOBALS['__twoinc_test_options'][$key] = [
                'enable_company_name' => $legacy,
                'enable_address_lookup' => 'yes',
            ];
            $gateway->init_settings();
            $migrate->invoke($gateway);

            // The stored row, so the admin checkbox renders the same answer.
            TinyAssert::same(
                $legacy,
                $GLOBALS['__twoinc_test_options'][$key]['enable_company_search'] ?? null,
                $description . ' (stored)'
            );
            TinyAssert::same(
                false,
                array_key_exists('enable_company_name', $GLOBALS['__twoinc_test_options'][$key]),
                $description . ' (legacy key retired)'
            );
            TinyAssert::same($legacy, $gateway->get_enable_company_search(), $description . ' (search)');
            TinyAssert::same($expected, $gateway->get_enable_address_lookup(), $description);
        }

        // Wired into the constructor, and reached before any get_option() read
        // memoises the current key's default into the settings blob.
        $GLOBALS['__twoinc_test_options'][$key] = [
            'enable_company_name' => 'no',
            'enable_address_lookup' => 'yes',
        ];
        $built = new WC_Twoinc();
        TinyAssert::same(
            'no',
            $GLOBALS['__twoinc_test_options'][$key]['enable_company_search'] ?? null,
            'the constructor carries a legacy row over'
        );
        TinyAssert::same('no', $built->get_enable_address_lookup(), 'and the gate follows it');

        // Already migrated, or never legacy: nothing is rewritten.
        $untouched = [
            [['enable_company_search' => 'yes', 'enable_company_name' => 'no'], 'a present current key wins'],
            [['enable_address_lookup' => 'yes'], 'no legacy row to carry over'],
        ];
        foreach ($untouched as [$stored, $description]) {
            $GLOBALS['__twoinc_test_options'][$key] = $stored;
            $gateway->init_settings();
            $migrate->invoke($gateway);
            TinyAssert::same($stored, $GLOBALS['__twoinc_test_options'][$key], $description);
        }

        // A blob holding both keys is the common pre-rename install that hit
        // Save afterwards; the migration leaves it alone, so the cleanup is
        // what retires the dead key.
        $drop = new ReflectionMethod(WC_Twoinc::class, 'drop_removed_settings');
        $drop->setAccessible(true);
        $GLOBALS['__twoinc_test_options'][$key] = [
            'enable_company_search' => 'yes',
            'enable_company_name' => 'no',
        ];
        $gateway->init_settings();
        $drop->invoke($gateway);
        TinyAssert::same(
            ['enable_company_search' => 'yes'],
            $GLOBALS['__twoinc_test_options'][$key],
            'the dead legacy key is dropped from an install that carries both'
        );
    }

    /**
     * TWO-25326: the standalone "Enable company name search
     * for other payment options" setting is removed outright — whether
     * company search shows for OTHER payment methods now follows the same
     * "Enable company search in address entry" checkbox directly, with no
     * independent toggle. Mirrors
     * testCompanySearchLocationSettingDroppedFromUpgradedInstalls above: the
     * admin field must be gone, and drop_removed_settings() must clean the
     * option key up on an install that saved it before removal.
     */
    private static function testEnableCompanySearchForOthersSettingDroppedFromUpgradedInstalls(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }
        };
        $gateway->init_form_fields();
        TinyAssert::same(
            false,
            array_key_exists('enable_company_search_for_others', $gateway->form_fields)
        );

        $key = $gateway->get_option_key();
        $drop = new ReflectionMethod(WC_Twoinc::class, 'drop_removed_settings');
        $drop->setAccessible(true);

        $GLOBALS['__twoinc_test_options'][$key] = [
            'enable_company_search_for_others' => 'yes',
            'api_key' => 'keep-me'
        ];
        $gateway->init_settings();
        $drop->invoke($gateway);
        TinyAssert::same(['api_key' => 'keep-me'], $GLOBALS['__twoinc_test_options'][$key]);
    }

    /**
     * The declined ("not available") box carries the same company-token
     * mechanism as the approved notice (TWO-25326): %1$s is the brand product
     * name, resolved here; %2$s is the buyer's captured company, left as the
     * {company} token for twoinc.js to substitute, since only the browser
     * knows it.
     */
    private static function testDeclinedBoxCarriesCompanyTemplate(): void
    {
        self::useTaglineBrand();
        $html = self::gateway()->build_payment_description();

        TinyAssert::true(
            strpos(
                $html,
                'twoinc-pay-box twoinc-err-payment-default hidden" role="alert" data-company-template="Taglinebrand is not'
                . ' available for this order by {company}"'
            ) !== false,
            'the declined box must carry the company template, brand name resolved, company tokenised'
        );

        // The no-company fallback text is still the box's own visible content.
        TinyAssert::true(
            strpos($html, 'Invoice purchase with Taglinebrand is not available for this order.') !== false,
            'the no-company fallback sentence must be unchanged'
        );
    }

    /**
     * The chips JS appends its own copy of the selected-term input inside
     * the chips container, and the LAST such input wins the POST. The
     * server-rendered one must therefore stay ahead of the container, or a
     * stale server value would override the buyer's chip selection.
     */
    private static function testSelectedTermInputPrecedesChipsContainer(): void
    {
        self::useTaglineBrand();
        // Payment terms must actually be enabled, or the input is never
        // rendered and this asserts nothing.
        $gateway = new class extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_merchant_available_terms(): array
            {
                return [14, 30, 60];
            }

            public function get_option($key, $empty_value = null)
            {
                if ($key === 'payment_terms_days') {
                    return [14, 30, 60];
                }
                return $empty_value ?? '';
            }
        };

        $html = $gateway->build_payment_description();
        $input = strpos($html, WC_Twoinc_Payment_Terms::TERM_FIELD);
        $chips = strpos($html, 'twoinc-term-chips');

        TinyAssert::true($input !== false, 'server-rendered term input missing');
        TinyAssert::true(
            $input < $chips,
            'server-rendered term input must precede the chips container'
        );
    }

    /**
     * A brand leaving checkout_subtitle_faq_url unset (the Two default)
     * emits no tagline wrapper at all — the reorder must not introduce an
     * empty div into vanilla checkout.
     */
    private static function testBrandWithoutTaglineEmitsNoTaglineBlock(): void
    {
        $html = self::gateway()->build_payment_description();
        TinyAssert::same(null, WC_Twoinc_Brand::get('checkout_subtitle_faq_url'));
        TinyAssert::true(
            strpos($html, 'twoinc-payment-subtitle') === false,
            'a brand with no tagline must emit no tagline block'
        );
    }

    /**
     * The tagline sentence is platform copy (a literal msgid gettext can
     * extract) and the brand contributes only the FAQ link target. Pinned
     * because the previous shape handed the whole sentence to __() as a
     * variable msgid, which no catalogue can ever carry (TWO-25270): a
     * brand's source-language tagline then rendered on every locale.
     */
    private static function testTaglineSentenceIsPlatformCopyWithBrandFaqLink(): void
    {
        self::useTaglineBrand();
        $html = self::gateway()->get_pay_subtitle();

        TinyAssert::same(
            '<div class="twoinc-payment-subtitle">For all companies, '
                . '<a href="https://taglinebrand.example/faq" target="_blank" rel="noopener">'
                . 'read more</a>.</div>',
            $html
        );

        // The literal passed to __() must appear verbatim in the catalogues,
        // or the string is unreachable for translators however it renders.
        $languages = dirname(__DIR__, 2) . '/languages/';
        $pot = file_get_contents($languages . 'twoinc-payment-gateway.pot');
        TinyAssert::true(
            strpos($pot, 'msgid "For all companies, %1$sread more%2$s."') !== false,
            'tagline msgid missing from the .pot — it would be untranslatable'
        );

        // And every locale that ships a tagline translation must still
        // carry it. Asserted against the COMPILED .mo, not the .po:
        // WordPress reads only the .mo, the pair is hand-maintained, and
        // the two ways this silently reverts to English on a Dutch shop —
        // a forgotten msgfmt, or a fuzzy marker (which msgfmt drops) — are
        // both invisible in the .po text. Binary strpos is enough: msgstrs
        // are stored verbatim in the .mo string table.
        $translated = [
            'nl_NL' => 'Voor alle bedrijven, %1$slees meer%2$s.',
            'nb_NO' => 'For alle bedrifter, %1$sles mer%2$s.',
            'sv_SE' => 'För alla företag, %1$släs mer%2$s.',
        ];
        foreach ($translated as $locale => $msgstr) {
            $mo = file_get_contents($languages . 'twoinc-payment-gateway-' . $locale . '.mo');
            TinyAssert::true(
                strpos($mo, $msgstr) !== false,
                "compiled $locale catalogue carries no tagline translation — that shop "
                    . 'would render English (recompile with msgfmt?)'
            );
            // The msgid has to match the source literal too, or the lookup
            // misses and WordPress renders English however good the msgstr
            // is. A msgid typo is otherwise undetectable here: __() is
            // stubbed to identity, so the render assertion above cannot see
            // it.
            TinyAssert::true(
                strpos($mo, 'For all companies, %1$sread more%2$s.') !== false,
                "compiled $locale msgid has drifted from the source literal"
            );
        }
        // Both placeholders are pinned by that same match, which carries
        // them verbatim — a msgstr that dropped %2$s would sprintf an
        // unclosed <a>, and wp_kses_post does not balance tags, so the
        // anchor would swallow the payment box. Asserting %1$s/%2$s
        // anywhere in a .mo separately would be vacuous: other msgstrs in
        // these catalogues carry both.
    }

    /**
     * The retired 'checkout_subtitle' key is inert: a brand declaring a
     * whole sentence there gets no tagline at all, never that sentence.
     * Pinned so a "legacy support" path cannot quietly restore the
     * variable-msgid render that made the tagline untranslatable.
     */
    private static function testRetiredFreeFormSubtitleKeyIsInert(): void
    {
        add_filter('twoinc_brand_file', static function () {
            return __DIR__ . '/fixtures/legacysubtitlebrand.php';
        });

        TinyAssert::same('', self::gateway()->get_pay_subtitle());
    }

    /**
     * A non-string FAQ URL yields no tagline rather than reaching esc_url,
     * which fatals on an array under PHP 8 and would take the checkout page
     * down. What this pins is the guard, not the fatal: the harness stubs
     * esc_url as identity (so dropping is_string fails here on the rendered
     * href, not on a TypeError), and for the same reason the sibling case —
     * a scheme real esc_url rejects, returning '' for the same guard to
     * drop — cannot be exercised at all.
     */
    private static function testNonStringBrandFaqUrlEmitsNoTagline(): void
    {
        add_filter('twoinc_brand_file', static function () {
            return __DIR__ . '/fixtures/badfaqurlbrand.php';
        });

        TinyAssert::same('', self::gateway()->get_pay_subtitle());
    }

    /**
     * The off switch: 'intent_approved_notice_enabled' => false suppresses
     * the notice entirely — no markup at all, since an empty div would
     * still occupy the payment box's spacing. Also pins that a `false`
     * overlay value survives the brand merge: array_merge keeps it, but a
     * falsy-means-absent filter anywhere in the loader would silently
     * turn the switch back on.
     */
    private static function testIntentApprovedNoticeDisabledBrandEmitsNoBlock(): void
    {
        add_filter('twoinc_brand_file', static function ($file) {
            return __DIR__ . '/fixtures/suppressednoticebrand.php';
        });
        TinyAssert::same(false, WC_Twoinc_Brand::get('intent_approved_notice_enabled'));

        $html = self::gateway()->build_payment_description();
        TinyAssert::true(
            strpos($html, 'twoinc-intent-approved') === false,
            'a brand disabling the notice must emit no notice block'
        );
    }

    /**
     * Switch on, no copy override (the Two defaults): the platform default
     * copy renders. The div's text is the no-company sentence and
     * data-company-template carries the company variant with the brand
     * name already resolved and the company name left as a token — the
     * server cannot know the buyer's company, so the JS substitutes it.
     */
    private static function testIntentApprovedNoticeDefaultBrandCarriesBothVariants(): void
    {
        TinyAssert::same(true, WC_Twoinc_Brand::get('intent_approved_notice_enabled'));
        TinyAssert::same(null, WC_Twoinc_Brand::get('intent_approved_notice'));

        $html = self::gateway()->build_payment_description();
        TinyAssert::true(
            strpos($html, 'twoinc-pay-box twoinc-intent-approved hidden') !== false,
            'the default brand must emit the notice block'
        );
        TinyAssert::true(
            strpos($html, 'Your invoice with Two is likely to be accepted, subject to additional checks.') !== false,
            'the notice text must be the no-company variant'
        );
        TinyAssert::true(
            strpos(
                $html,
                'data-company-template="This order by {company} is likely to be accepted by Two"'
            ) !== false,
            'the notice must carry the company variant, brand name resolved, company name tokenised'
        );
    }

    /**
     * The copy override: a non-empty brand string is the company-variant
     * template, used verbatim. The no-company fallback stays the platform
     * default — this layer cannot drop a clause out of arbitrary copy.
     */
    private static function testIntentApprovedNoticeBrandTemplateUsedVerbatim(): void
    {
        add_filter('twoinc_brand_file', static function ($file) {
            return __DIR__ . '/fixtures/customnoticebrand.php';
        });

        $html = self::gateway()->build_payment_description();
        TinyAssert::true(
            strpos($html, 'data-company-template="Brand copy: Customnoticebrand may accept this for {company}."') !== false,
            'a brand template must be used verbatim for the company variant'
        );
        TinyAssert::true(
            strpos($html, 'Your invoice with Customnoticebrand is likely to be accepted, subject to additional checks.') !== false,
            'the no-company fallback stays the platform default copy'
        );
    }

    /**
     * Empty and whitespace-only copy overrides are INERT (TWO-25218): both
     * render the platform default copy with the notice ON. '' used to mean
     * "suppressed"; a stale overlay still carrying one must degrade to the
     * default wording, not to a broken store and not to a silent off.
     */
    private static function testIntentApprovedNoticeEmptyCopyOverrideIsInert(): void
    {
        foreach (['inertemptynoticebrand', 'blanknoticecopybrand'] as $fixture) {
            WC_Twoinc_Brand::reset();
            remove_all_filters('twoinc_brand_file');
            add_filter('twoinc_brand_file', static function ($file) use ($fixture) {
                return __DIR__ . '/fixtures/' . $fixture . '.php';
            });

            $product = WC_Twoinc_Brand::get('product_name');
            $html = self::gateway()->build_payment_description();
            TinyAssert::true(
                strpos($html, 'twoinc-pay-box twoinc-intent-approved hidden') !== false,
                $fixture . ': an inert copy override must still emit the notice block'
            );
            TinyAssert::true(
                strpos($html, 'Your invoice with ' . $product . ' is likely to be accepted, subject to additional checks.') !== false,
                $fixture . ': an inert copy override must render the platform default copy'
            );
            TinyAssert::true(
                strpos(
                    $html,
                    'data-company-template="This order by {company} is likely to be accepted by ' . $product . '"'
                ) !== false,
                $fixture . ': the company variant must be the platform default copy too'
            );
        }
    }

    /**
     * Absent switch means the documented default true. Unreachable through
     * a brand file (brands/two.php always declares the key), so the
     * resolved config is reflected into the loader with the key removed —
     * which is the shape a brand overlay predating the key resolves to
     * against a stale base.
     */
    private static function testIntentApprovedNoticeSwitchAbsentDefaultsOn(): void
    {
        $config = WC_Twoinc_Brand::config();
        unset($config['intent_approved_notice_enabled']);
        $cache = new ReflectionProperty(WC_Twoinc_Brand::class, 'config');
        $cache->setAccessible(true);
        $cache->setValue(null, $config);

        TinyAssert::same(null, WC_Twoinc_Brand::get('intent_approved_notice_enabled'));
        TinyAssert::true(
            strpos(self::gateway()->build_payment_description(), 'twoinc-intent-approved') !== false,
            'an absent switch must default to the notice being shown'
        );
        TinyAssert::same([], $GLOBALS['__twoinc_test_logs'], 'absent is the documented default, not an error');
    }

    /**
     * Must not regress: a third-party overlay declaring NEITHER notice key
     * keeps the notice ON, with the platform default copy.
     */
    private static function testIntentApprovedNoticeOverlayDeclaringNothingKeepsNoticeOn(): void
    {
        add_filter('twoinc_brand_file', static function ($file) {
            return __DIR__ . '/fixtures/silentnoticebrand.php';
        });
        TinyAssert::same('silentnoticebrand', WC_Twoinc_Brand::get('code'));

        $html = self::gateway()->build_payment_description();
        TinyAssert::true(
            strpos($html, 'twoinc-pay-box twoinc-intent-approved hidden') !== false,
            'an overlay with no notice opinion must keep the notice on'
        );
        TinyAssert::true(
            strpos($html, 'Your invoice with Silentnoticebrand is likely to be accepted, subject to additional checks.') !== false,
            'and must render the platform default copy'
        );
    }

    /**
     * A non-bool switch is a reported error and then the documented
     * default true — never a silent third behaviour, and never a throw on
     * a buyer-facing render. The log line has to name the key, the
     * offending value's type and the brand code, or a store operator
     * cannot act on it.
     */
    private static function testIntentApprovedNoticeInvalidSwitchReportsAndDefaultsOn(): void
    {
        add_filter('twoinc_brand_file', static function ($file) {
            return __DIR__ . '/fixtures/invalidnoticeswitchbrand.php';
        });
        TinyAssert::same('', WC_Twoinc_Brand::get('intent_approved_notice_enabled'));

        $html = self::gateway()->build_payment_description();
        TinyAssert::true(
            strpos($html, 'twoinc-pay-box twoinc-intent-approved hidden') !== false,
            'an invalid switch must fall back to the notice being shown'
        );

        TinyAssert::same(1, count($GLOBALS['__twoinc_test_logs']), 'the invalid switch must be reported exactly once');
        $entry = $GLOBALS['__twoinc_test_logs'][0];
        TinyAssert::same('error', $entry['level']);
        TinyAssert::same('twoinc-payment-gateway', $entry['context']['source'] ?? null);
        TinyAssert::true(
            strpos($entry['message'], 'intent_approved_notice_enabled') !== false,
            'the log line must name the offending key'
        );
        TinyAssert::true(
            strpos($entry['message'], 'string') !== false,
            'the log line must name the offending value type'
        );
        TinyAssert::true(
            strpos($entry['message'], 'invalidnoticeswitchbrand') !== false,
            'the log line must name the brand code'
        );
    }

    /**
     * A brand setting 'intent_declined_notice_enabled' => false suppresses
     * the declined ("not available") box entirely — no markup at all, same
     * as the approved notice's own off switch. The approved notice and
     * loader (untouched by this fixture) must survive, since the two
     * switches are independent.
     */
    private static function testIntentDeclinedNoticeSuppressed(): void
    {
        add_filter('twoinc_brand_file', static function ($file) {
            return __DIR__ . '/fixtures/declinednoticesuppressedbrand.php';
        });
        TinyAssert::same(false, WC_Twoinc_Brand::get('intent_declined_notice_enabled'));

        $html = self::gateway()->build_payment_description();
        TinyAssert::true(
            strpos($html, 'twoinc-err-payment-default') === false,
            'a brand disabling the declined notice must emit no notice block'
        );
        TinyAssert::true(
            strpos($html, 'twoinc-pay-box twoinc-intent-approved hidden') !== false,
            'the approved notice must survive the declined notice being suppressed'
        );
    }

    /**
     * The order-intent loading state renders the shared spinner GIF beside
     * the VISIBLE words "Checking availability" — the cross-platform target
     * agreed 2026-08-04 for TWO-25326, the same asset and the same sentence
     * on all four checkouts.
     *
     * Both halves of the thing this replaces are asserted gone, because
     * either surviving reproduces the reported bug: the three dots (this
     * checkout was the only one of the four showing no words at all) and the
     * `.twoinc-sr-only` wrapper that kept the sentence off screen. The dot
     * RULE must survive in the stylesheet, though — the term-chip fee quote
     * still uses it, and deleting it with this markup would take the chips'
     * loading state out with it.
     */
    private static function testIntentLoaderRendersTheSharedSpinnerAndVisibleText(): void
    {
        $html = self::gateway()->build_payment_description();
        // Asserted as ONE composed string rather than three independent
        // substring checks: separate checks pass however the nodes are ordered
        // or nested, and "spinner, then sentence, both direct children of the
        // announced region" is the thing being pinned.
        TinyAssert::true(
            strpos(
                $html,
                '<div class="twoinc-pay-box twoinc-loader hidden" role="status">'
                . '<span class="twoinc-loader__spinner" aria-hidden="true"></span>'
                . '<span class="twoinc-loader__text">Checking availability</span>'
                . '</div>'
            ) !== false,
            'the loader must render the spinner then the visible sentence, inside the announced region'
        );
        TinyAssert::true(
            strpos($html, 'twoinc-dots') === false,
            'the wordless three-dot pulse must be gone from the loader markup'
        );
        TinyAssert::true(
            strpos($html, 'twoinc-sr-only') === false,
            'and the sentence must no longer be hidden behind a screen-reader-only span'
        );

        // What the STYLESHEET does with these classes — the spinner's paint, the
        // verdict colours, the loader's layout — is asserted in
        // tests/js/intent-loading-state.test.js against jsdom's real cascade.
        // Raw-text greps over the CSS were tried here first and were wrong three
        // ways: blind to a commented-out declaration, blind to a later overriding
        // rule, and blind to an at-rule-wrapped copy.
        //
        // The asset's existence still belongs here, though: it is a file in the
        // release tree, not a computed style, and a background-image URL pointing
        // at nothing fails silently — no console error, just no motion.
        TinyAssert::true(
            is_file(dirname(__DIR__, 2) . '/assets/images/loader.gif'),
            'the spinner asset must exist in the tree the stylesheet resolves against'
        );

        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/css/twoinc.css');
        TinyAssert::true(
            strpos($css, '.twoinc-dots {') !== false,
            'the shared dot rule must survive for the term-chip fee quote'
        );
        TinyAssert::same(
            1,
            preg_match_all('/@keyframes\s+twoinc-dot-pulse/', $css),
            'exactly one dot animation may be declared'
        );
        TinyAssert::same(
            0,
            preg_match_all('/@keyframes\s+spin|loader\.svg/', $css),
            'the retired rotating spinner must be gone from the stylesheet'
        );
    }

    /**
     * The verdict boxes hold a bare sentence — no title, no nested markup — on
     * all three (TWO-25326, 2026-08-04).
     *
     * The colour and border that make them read as verdicts rather than as tile
     * copy live in the stylesheet, and are asserted against jsdom's real cascade
     * in tests/js/intent-loading-state.test.js. What is markup, and so belongs
     * here: the PrestaShop box grew a marketing heading above its sentence, that
     * heading is dropped in the same pass, and this platform must not grow one.
     * All three boxes are checked, not only the phone-number box, which is the
     * one box a heading would never have been added to.
     */
    private static function testIntentVerdictBoxesHoldABareSentence(): void
    {
        $html = self::gateway()->build_payment_description();

        foreach (
            [
                'twoinc-intent-approved' => 'the approved notice',
                'twoinc-err-payment-default' => 'the "not available" box',
                'twoinc-err-phone-number' => 'the phone-number box',
                'twoinc-err-no-company' => 'the company-required notice',
            ] as $class => $label
        ) {
            TinyAssert::same(
                1,
                preg_match(
                    // `[^<]+`, not `[^<]*`: an EMPTY box passed the star form,
                    // and a verdict box with no sentence in it is exactly as
                    // broken as one with a heading above it.
                    '#<div class="twoinc-pay-box ' . preg_quote($class, '#') . ' hidden"[^>]*>[^<]+</div>#',
                    $html
                ),
                $label . ' must hold a bare sentence, with no title or nested markup'
            );
        }
    }

    /**
     * Every verdict box is announced.
     *
     * The loader carried role="status" and the three boxes carried nothing, so a
     * screen-reader buyer heard that a check had started and never heard how it
     * ended — and the colour this pass adds does nothing for them. Asserted per
     * box because the failure mode is one of the three being missed, and
     * asserted on the role NAME because polite/assertive is a deliberate split:
     * an approval can wait for a gap in speech, a decline has just deselected
     * the payment method under the buyer.
     */
    private static function testIntentVerdictBoxesAreAnnounced(): void
    {
        $html = self::gateway()->build_payment_description();

        foreach (
            [
                'twoinc-loader' => 'status',
                'twoinc-intent-approved' => 'status',
                'twoinc-err-payment-default' => 'alert',
                'twoinc-err-phone-number' => 'alert',
                'twoinc-err-no-company' => 'status',
            ] as $class => $role
        ) {
            TinyAssert::same(
                1,
                preg_match(
                    '#<div class="twoinc-pay-box ' . preg_quote($class, '#') . ' hidden" role="'
                        . $role . '"#',
                    $html
                ),
                $class . ' must carry role="' . $role . '"'
            );
        }
    }

    /**
     * TWO-25224: the switch governs the reassurance messaging around the
     * order-intent pre-check, and the loading state is part of that — a
     * brand that declined the approval sentence was still announcing
     * "Checking availability" while the check ran.
     *
     * The two ERROR boxes are NOT gated by the approved-notice switch (a
     * merchant who wants no reassurance still needs failures surfaced, or
     * a declined buyer sees nothing at all) — the declined box has its own
     * independent switch, tested separately. This test fails if either
     * half regresses — the loader coming back, or the error boxes
     * disappearing with it.
     */
    private static function testIntentLoaderSuppressedWithTheNoticeButErrorBoxesSurvive(): void
    {
        add_filter('twoinc_brand_file', static function ($file) {
            return __DIR__ . '/fixtures/suppressednoticebrand.php';
        });
        TinyAssert::same(false, WC_Twoinc_Brand::get('intent_approved_notice_enabled'));

        $html = self::gateway()->build_payment_description();
        TinyAssert::true(
            strpos($html, 'twoinc-loader') === false,
            'a brand disabling the notice must emit no order-intent loading state'
        );
        TinyAssert::true(
            strpos($html, 'Checking availability') === false,
            'and none of the loading copy either — it is on-screen text now, so it would be plainly visible'
        );
        TinyAssert::true(
            strpos($html, 'twoinc-pay-box twoinc-err-payment-default hidden') !== false,
            'the default payment error box must survive the notice being off'
        );
        TinyAssert::true(
            strpos($html, 'twoinc-pay-box twoinc-err-phone-number hidden') !== false,
            'the phone-number error box must survive the notice being off'
        );
    }

    /**
     * TWO-25326: the standalone company-tile label woocommerce-plugin
     * PR #431 originally tested
     * is gone outright, on every brand, notice switch or not — it is
     * superseded, not conditional. The company-search tile slot that replaces
     * its POSITION is unrelated to the notice switch entirely: it exists to
     * let the location SETTING move the search control into the tile, which
     * has nothing to do with whether the approved-intent reassurance copy is
     * on. It must therefore render on BOTH a brand that suppresses the notice
     * and one that does not.
     *
     * The declined ("not available") box is the one still worth pinning
     * against the switch here (TWO-25224's rule, extended by TWO-25326's new
     * company template): it is NOT gated on 'intent_approved_notice_enabled'
     * (it has its own independent switch, tested separately), so its
     * data-company-template must survive even on a brand that suppresses
     * the approved notice entirely.
     */
    private static function testCompanySearchTileSlotAndDeclinedTemplateSurviveNoticeSuppression(): void
    {
        add_filter('twoinc_brand_file', static function ($file) {
            return __DIR__ . '/fixtures/suppressednoticebrand.php';
        });
        TinyAssert::same(false, WC_Twoinc_Brand::get('intent_approved_notice_enabled'));

        $html = self::gateway()->build_payment_description();
        TinyAssert::true(
            strpos($html, 'twoinc-company-tile-label') === false,
            'the superseded standalone company tile label must never be emitted'
        );
        TinyAssert::true(
            strpos($html, '<div class="twoinc-company-search-tile-slot hidden"></div>') !== false,
            'the tile slot must still render on a brand that suppresses the approved notice'
        );
        TinyAssert::true(
            strpos(
                $html,
                'twoinc-pay-box twoinc-err-payment-default hidden" role="alert" data-company-template="Suppressednoticebrand'
                . ' is not available for this order by {company}"'
            ) !== false,
            'the declined box\'s company template must survive the approved notice being suppressed'
        );

        self::reset();
        self::useTaglineBrand();
        $enabled_html = self::gateway()->build_payment_description();
        TinyAssert::true(
            strpos($enabled_html, '<div class="twoinc-company-search-tile-slot hidden"></div>') !== false,
            'the tile slot must also render on a brand with the notice on'
        );
    }

    /**
     * Enqueued asset versions must key off the asset file's own mtime, not
     * the static plugin version — a CDN/browser cache-busting fix. Two real
     * files with different mtimes must resolve to different versions, and
     * touching one file must not change the other's version.
     */
    private static function testAssetVersionTracksFileMtimeNotPluginVersion(): void
    {
        $js = WC_TWOINC_PLUGIN_PATH . 'assets/js/twoinc.js';
        $css = WC_TWOINC_PLUGIN_PATH . 'assets/css/twoinc.css';

        TinyAssert::same((string) filemtime($js), twoinc_get_asset_version('assets/js/twoinc.js'));
        TinyAssert::same((string) filemtime($css), twoinc_get_asset_version('assets/css/twoinc.css'));

        // Bumping one file's mtime changes only that file's resolved version.
        $original_js_mtime = filemtime($js);
        $css_version_before = twoinc_get_asset_version('assets/css/twoinc.css');
        try {
            touch($js, $original_js_mtime + 3600);
            TinyAssert::same((string) ($original_js_mtime + 3600), twoinc_get_asset_version('assets/js/twoinc.js'));
            TinyAssert::same($css_version_before, twoinc_get_asset_version('assets/css/twoinc.css'));
        } finally {
            touch($js, $original_js_mtime);
        }
    }

    /**
     * A missing/renamed asset must fall back to the plugin version string,
     * not emit a PHP warning or an empty `?ver=` argument.
     */
    private static function testAssetVersionFallsBackToPluginVersionWhenFileMissing(): void
    {
        $GLOBALS['__twoinc_test_plugin_version'] = '9.9.9-test';
        try {
            TinyAssert::same('9.9.9-test', twoinc_get_asset_version('assets/js/does-not-exist.js'));
        } finally {
            unset($GLOBALS['__twoinc_test_plugin_version']);
        }
    }

    /**
     * TWO-25326 follow-up (2026-08-05 incident). Before this change, EVERY
     * non-200 response — an actual 401/403, a Two 5xx, or a network
     * failure that never got a response at all — was treated identically
     * as "invalid key" everywhere this plugin surfaces the outcome. These
     * assert categorize_verification_result() actually tells them apart.
     */
    private static function testCategorizeVerificationResultDistinguishesFailureReasons(): void
    {
        TinyAssert::same('ok', WC_Twoinc::categorize_verification_result(['body' => ['id' => '1'], 'code' => 200])['status']);
        TinyAssert::same('invalid_key', WC_Twoinc::categorize_verification_result(['body' => [], 'code' => 401])['status']);
        TinyAssert::same('invalid_key', WC_Twoinc::categorize_verification_result(['body' => [], 'code' => 403])['status']);
        TinyAssert::same('service_error', WC_Twoinc::categorize_verification_result(['body' => [], 'code' => 500])['status']);
        TinyAssert::same('service_error', WC_Twoinc::categorize_verification_result(['body' => [], 'code' => 503])['status']);
        TinyAssert::same('unreachable', WC_Twoinc::categorize_verification_result(['error' => 'unreachable', 'code' => null])['status']);
        TinyAssert::same('not_configured', WC_Twoinc::categorize_verification_result(null)['status']);
        $other = WC_Twoinc::categorize_verification_result(['body' => [], 'code' => 404]);
        TinyAssert::same('error', $other['status']);
        TinyAssert::same(404, $other['code']);
    }

    /**
     * verify_api_key() itself must not collapse "not configured" (no
     * key/host) and "unreachable" (a real network/timeout failure talking
     * to Two) into the same falsy return — that is exactly the distinction
     * an admin diagnosing today's routing incident needed.
     */
    private static function testVerifyApiKeyDistinguishesUnreachableFromNotConfigured(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public $options = ['api_key' => 'key'];
            public $host = 'https://api.example';
            public $wp_error_response = true;

            public function __construct()
            {
            }

            public function get_twoinc_checkout_host()
            {
                return $this->host;
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                return $this->wp_error_response ? new WP_Error('http_request_failed', 'timed out') : false;
            }
        };

        TinyAssert::same('unreachable', WC_Twoinc::categorize_verification_result($gateway->verify_api_key())['status']);

        // No host configured at all: a fundamentally different situation
        // from a reachable host that times out, and must stay distinct.
        $gateway->host = '';
        TinyAssert::same(null, $gateway->verify_api_key());
        TinyAssert::same('not_configured', WC_Twoinc::categorize_verification_result($gateway->verify_api_key())['status']);
    }

    /**
     * Gateway for a settings save. $checkout_host_configured false leaves no
     * API host to send to, which is the one way the save reaches the
     * 'not_configured' verdict.
     */
    private static function save_gateway(bool $checkout_host_configured): WC_Twoinc
    {
        return new class ($checkout_host_configured) extends WC_Twoinc {
            private $checkout_host_configured;

            public function __construct($checkout_host_configured)
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
                $this->checkout_host_configured = $checkout_host_configured;
            }

            public function get_twoinc_checkout_host()
            {
                return $this->checkout_host_configured ? parent::get_twoinc_checkout_host() : '';
            }

            public function get_merchant_available_terms(): array
            {
                return [14, 30, 60, 90];
            }
        };
    }

    /**
     * The settings save reverted the submitted API key to the
     * stored one on EVERY non-200, a network failure included. On a fresh
     * install the stored key is empty, so a merchant could not configure
     * the plugin at all while Two was unreachable — and the key they were
     * typing may be the one that would have made the shop resolvable.
     *
     * Drives the real save and asserts the PERSISTED option, so a save that
     * silently discards the submitted value fails here.
     */
    private static function testOnlyARejectedApiKeyRevertsOnSave(): void
    {
        // [canned verify_api_key response, key that must be persisted, the
        // notice it must carry, whether that notice blocks, whether an API
        // host resolves at all, why].
        $cases = [
            [new WP_Error('http_request_failed', 'could not resolve host'), 'new-key', 'could not be reached', false, true, 'a connection failure must not discard the submitted key'],
            [false, 'new-key', 'could not be reached', false, true, 'a timeout that returns nothing must not discard the submitted key'],
            [['response' => ['code' => 500], 'body' => '{}'], 'new-key', 'returned an error', false, true, 'a service error must not discard the submitted key'],
            [['response' => ['code' => 401], 'body' => '{}'], 'old-key', 'rejected that API key', true, true, 'a 401 rejection must keep the stored key'],
            [['response' => ['code' => 403], 'body' => '{}'], 'old-key', 'rejected that API key', true, true, 'a 403 rejection must keep the stored key'],
            [['response' => ['code' => 200], 'body' => '{"id":"merchant-1","short_name":"shop"}'], 'new-key', 'API key verified', false, true, 'a verified key must persist'],
            [['response' => ['code' => 200], 'body' => '{}'], 'new-key', 'returned an error', false, true, 'a 200 carrying no merchant record is not a verification'],
            [['response' => ['code' => 200], 'body' => '<html><body>Sign in to continue</body></html>'], 'new-key', 'returned an error', false, true, 'an unreadable 200 must not be reported as verified'],
            [['response' => ['code' => 200], 'body' => '{"id":"merchant-1"}'], 'new-key', 'no environment is configured', false, false, 'with no host resolved nothing was sent, so no error can be reported'],
        ];

        foreach ($cases as [$response, $expected_key, $notice, $blocking, $host_configured, $description]) {
            $gateway = self::save_gateway($host_configured);
            $gateway->init_form_fields();
            $option_key = $gateway->get_option_key();
            $GLOBALS['__twoinc_test_options'][$option_key] = [
                'api_key' => 'old-key',
                'title' => 'stored title',
            ];
            $gateway->init_settings();
            $GLOBALS['__twoinc_test_http_response'] = $response;
            $GLOBALS['__twoinc_test_admin_messages'] = [];
            $GLOBALS['__twoinc_test_admin_errors'] = [];
            $gateway->test_post_data = [
                $gateway->get_field_key('api_key') => 'new-key',
                $gateway->get_field_key('title') => 'edited title',
                // The settings form always posts the term checkboxes; an absent group is the
                // merchant unticking every term, which is refused.
                $gateway->get_field_key('payment_terms_days') => ['30'],
            ];
            $gateway->process_admin_options();
            $saved = get_option($option_key, []);

            TinyAssert::same($expected_key, $saved['api_key'] ?? null, $description);
            TinyAssert::same('edited title', $saved['title'] ?? null, $description . ' — and a sibling field in the same save must land');

            $bucket = $blocking ? $GLOBALS['__twoinc_test_admin_errors'] : $GLOBALS['__twoinc_test_admin_messages'];
            $other = $blocking ? $GLOBALS['__twoinc_test_admin_messages'] : $GLOBALS['__twoinc_test_admin_errors'];
            TinyAssert::true(
                strpos(implode("\n", $bucket), $notice) !== false,
                $description . ' — and say why in the right notice bucket'
            );
            TinyAssert::same([], $other, $description . ' — and nothing in the other bucket');
        }
    }

    /**
     * The key and environment are saved as one pair or not at all, and a pair
     * Two could not judge never replaces one it last accepted (TWO-27109).
     */
    private static function testTheKeyAndEnvironmentSaveAsOnePair(): void
    {
        $down = new WP_Error('http_request_failed', 'could not resolve host');
        $ok = ['response' => ['code' => 200], 'body' => '{"id":"merchant-1","short_name":"shop"}'];
        $no = ['response' => ['code' => 401], 'body' => '{}'];
        $sandbox = 'https://api.sandbox.two.inc';
        $production = 'https://api.two.inc';
        // [saved key, saved env, last verdict, typed key, posted env, Two's answer,
        //  saved key after, saved env after, notice (null: the pair is not judged), blocking, host judged against, why]
        $cases = [
            ['old-key', 'sandbox', null, '', 'sandbox', $ok, 'old-key', 'sandbox', null, false, null, 'an empty key field keeps the saved key and judges nothing'],
            ['old-key ', 'sandbox', null, '', 'sandbox', $ok, 'old-key', 'sandbox', null, false, null, 'a saved key with stray spaces is the same key'],
            ['old-key', 'sandbox', null, '', 'production', $ok, 'old-key', 'production', 'API key verified', false, $production, 'a new environment is checked with the saved key against that environment'],
            ['old-key', 'sandbox', null, '', 'production', $no, 'old-key', 'sandbox', 'rejected that API key', true, $production, 'a key the new environment rejects keeps the environment too'],
            ['old-key', 'sandbox', null, ' new-key ', 'sandbox', $ok, 'new-key', 'sandbox', 'API key verified', false, $sandbox, 'a typed key is trimmed and checked against its environment'],
            ['old-key', 'sandbox', 'ok', 'new-key', 'production', $down, 'old-key', 'sandbox', 'could not check', true, $production, 'an unjudged pair never replaces one Two last accepted'],
            ['old-key', 'sandbox', 'legacy-ok', 'new-key', 'sandbox', $down, 'old-key', 'sandbox', 'could not check', true, $sandbox, 'a shop mid-upgrade keeps the verdict from the old cache'],
            ['old-key', 'sandbox', 'invalid', 'new-key', 'sandbox', $down, 'new-key', 'sandbox', 'could not be reached', false, $sandbox, 'a pair Two last rejected may be replaced while Two is down'],
            ['old-key', 'sandbox', null, 'new-key', 'sandbox', $down, 'new-key', 'sandbox', 'could not be reached', false, $sandbox, 'with no verdict at all the merchant can still save'],
            ['old-key', 'SANDBOX ', 'ok', 'new-key', 'sandbox', $down, 'old-key', 'SANDBOX ', 'could not check', true, $sandbox, 'a legacy spelling of the environment finds its own verdict'],
            ['', 'sandbox', null, 'new-key', 'production', $down, 'new-key', 'production', 'could not be reached', false, $production, 'a fresh install saves a pair Two could not judge'],
        ];

        foreach ($cases as [$key, $env, $verdict, $typed, $posted_env, $response, $want_key, $want_env, $notice, $blocking, $host, $description]) {
            $GLOBALS['__twoinc_test_options'] = [];
            $GLOBALS['__twoinc_test_transients'] = [];
            $GLOBALS['__twoinc_test_http_calls'] = [];
            if ($verdict === 'legacy-ok') {
                set_transient(WC_Twoinc::verification_cache_key($key), ['status' => 'ok', 'code' => 200]);
            } elseif ($verdict !== null) {
                update_option(WC_Twoinc_Brand::prefixed_name('api_key_verdicts'), [md5($key . '|sandbox') => $verdict]);
            }
            $gateway = self::save_gateway(true);
            $gateway->init_form_fields();
            $option_key = $gateway->get_option_key();
            $GLOBALS['__twoinc_test_options'][$option_key] = ['api_key' => $key, 'checkout_env' => $env, 'title' => 'stored title'];
            $gateway->init_settings();
            $GLOBALS['__twoinc_test_http_response'] = $response;
            $GLOBALS['__twoinc_test_admin_messages'] = [];
            $GLOBALS['__twoinc_test_admin_errors'] = [];
            $gateway->test_post_data = [
                $gateway->get_field_key('api_key') => $typed,
                $gateway->get_field_key('checkout_env') => $posted_env,
                $gateway->get_field_key('title') => 'edited title',
                $gateway->get_field_key('payment_terms_days') => ['30'],
            ];
            $gateway->process_admin_options();
            $saved = get_option($option_key, []);

            TinyAssert::same([$want_key, $want_env], [$saved['api_key'] ?? null, $saved['checkout_env'] ?? null], $description);
            TinyAssert::same('edited title', $saved['title'] ?? null, $description . ': other fields still save');
            $verifies = array_values(array_filter(array_column($GLOBALS['__twoinc_test_http_calls'], 'url'), static function ($url) {
                return strpos($url, '/v1/merchant/verify_api_key') !== false;
            }));
            // An unjudged save makes no check of its own (no notice says one ran); the tax code section may still read the saved key's profile.
            if ($host !== null) {
                TinyAssert::same($host, (string) preg_replace('#^(https://[^/]+).*$#', '$1', (string) ($verifies[0] ?? '')), $description . ': host the key was checked against');
            }
            $errors = implode("\n", $GLOBALS['__twoinc_test_admin_errors']);
            $messages = implode("\n", $GLOBALS['__twoinc_test_admin_messages']);
            if ($notice === null) {
                TinyAssert::same(['', ''], [$errors, $messages], $description . ': no notice');
            } else {
                TinyAssert::true(strpos($blocking ? $errors : $messages, $notice) !== false, $description . ": notice [$errors|$messages]");
                TinyAssert::same($blocking ? 1 : 0, count($GLOBALS['__twoinc_test_admin_errors']), $description . ": one error, the pair's [$errors]");
                TinyAssert::same('', $blocking ? $messages : $errors, $description . ': nothing in the other bucket');
            }
        }
        unset($GLOBALS['__twoinc_test_http_response']);

        // Checks of other keys, however many, never push out the saved pair's verdict.
        $GLOBALS['__twoinc_test_options'] = [];
        $GLOBALS['__twoinc_test_transients'] = [];
        $gateway = self::save_gateway(true);
        $gateway->init_form_fields();
        $option_key = $gateway->get_option_key();
        $GLOBALS['__twoinc_test_options'][$option_key] = ['api_key' => 'old-key', 'checkout_env' => 'sandbox', 'title' => 'stored title'];
        $gateway->init_settings();
        $gateway->cache_verification_result('old-key', ['code' => 200, 'body' => ['id' => 'merchant-1']]);
        for ($i = 1; $i <= 12; $i++) {
            $gateway->cache_verification_result('typed-key-' . $i, ['code' => 401, 'body' => []]);
        }
        $GLOBALS['__twoinc_test_transients'] = [];
        $GLOBALS['__twoinc_test_http_response'] = $down;
        $GLOBALS['__twoinc_test_admin_errors'] = [];
        $gateway->test_post_data = [
            $gateway->get_field_key('api_key') => 'new-key',
            $gateway->get_field_key('checkout_env') => 'sandbox',
            $gateway->get_field_key('payment_terms_days') => ['30'],
        ];
        $gateway->process_admin_options();
        TinyAssert::same('old-key', get_option($option_key, [])['api_key'] ?? null, 'twelve checks of other keys later, an outage save still keeps the pair Two accepted');
        unset($GLOBALS['__twoinc_test_http_response']);
    }

    /**
     * The settings page's live check verifies a typed key against the
     * environment chosen on the form, saved or not, as the save does
     * (TWO-27300). Only a check against the saved environment speaks for
     * checkout's cache.
     */
    private static function testTheLiveKeyCheckUsesTheEnvironmentChosenOnTheForm(): void
    {
        $ok = ['response' => ['code' => 200], 'body' => '{"id":"merchant-1","short_name":"shop"}'];
        $sandbox = 'https://api.sandbox.two.inc';
        $production = 'https://api.two.inc';
        $staging = 'https://api.staging.two.inc';
        // Staging is offered only on Two's infrastructure, or where it is stored.
        putenv('TWO_INTERNAL_ENVIRONMENTS');
        // [saved env, posted mode, host checked against, checkout cache warmed, why]
        $cases = [
            ['sandbox', 'staging', $sandbox, true, 'staging, not offered: the saved environment is checked'],
            ['staging', 'staging', $staging, true, 'staging, offered because it is stored: staging is checked'],
            ['sandbox', 'production', $production, false, 'env switched, unsaved: the chosen environment is checked'],
            ['production', 'sandbox', $sandbox, false, 'env switched back, unsaved: the chosen environment is checked'],
            ['sandbox', 'sandbox', $sandbox, true, 'env unchanged: the saved environment is checked'],
            ['sandbox', null, $sandbox, true, 'mode missing: the saved environment is checked'],
            ['sandbox', 'development', $sandbox, true, 'unknown mode: the saved environment is checked'],
            ['sandbox', 'Production', $sandbox, true, 'only the stored spelling is a known mode'],
            ['sandbox', ['production'], $sandbox, true, 'a non-string mode: the saved environment is checked'],
        ];
        foreach ($cases as [$saved_env, $posted, $host, $cached, $description]) {
            $GLOBALS['__twoinc_test_options'] = [];
            $GLOBALS['__twoinc_test_transients'] = [];
            $GLOBALS['__twoinc_test_http_calls'] = [];
            $GLOBALS['__twoinc_test_http_response'] = $ok;
            $gateway = self::save_gateway(true);
            $gateway->init_form_fields();
            $GLOBALS['__twoinc_test_options'][$gateway->get_option_key()] = ['api_key' => 'old-key', 'checkout_env' => $saved_env];
            $gateway->init_settings();

            $verdict = $gateway->verify_key_for_live_check('typed-key', $posted);

            $verifies = array_values(array_filter(array_column($GLOBALS['__twoinc_test_http_calls'], 'url'), static function ($url) {
                return strpos($url, '/v1/merchant/verify_api_key') !== false;
            }));
            TinyAssert::same(1, count($verifies), $description . ': one check');
            TinyAssert::same($host, (string) preg_replace('#^(https://[^/]+).*$#', '$1', (string) $verifies[0]), $description . ': host');
            TinyAssert::same(['ok', 'merchant-1'], [$verdict['status'], $verdict['body']['id'] ?? null], $description . ': verdict and merchant');
            TinyAssert::same($cached, get_transient(WC_Twoinc::verification_cache_key('typed-key')) !== false, $description . ': checkout cache');
            TinyAssert::same($saved_env, $gateway->get_option('checkout_env'), $description . ': the saved environment is unchanged');
        }
        unset($GLOBALS['__twoinc_test_http_response']);
    }

    /** A vendor name is printable ASCII of at most 255 characters, refused alone, and a saved one is grandfathered (TWO-27109). */
    private static function testTheVendorNameIsPrintableAsciiOfAtMost255(): void
    {
        // [saved, posted, saved after, refused, why]
        $cases = [
            ['', 'North Warehouse', 'North Warehouse', false, 'plain ASCII saves'],
            ['', '  North Warehouse  ', 'North Warehouse', false, 'surrounding spaces are trimmed'],
            ['Old', '', '', false, 'blank clears it'],
            ['Old', str_repeat('a', 255), str_repeat('a', 255), false, '255 characters is the limit'],
            ['Old', str_repeat('a', 256), 'Old', true, 'one more is refused'],
            ['', 'Caf' . "\u{e9}" . ' Nord', '', true, 'an accented letter is refused'],
            ['Old', "North\nWarehouse", 'Old', true, 'a line break is refused'],
            ['Caf' . "\u{e9}" . ' Nord', 'Caf' . "\u{e9}" . ' Nord', 'Caf' . "\u{e9}" . ' Nord', false, 'a name saved before the rule, posted back unchanged, is let through'],
            ['Caf' . "\u{e9}" . ' &amp; Co', 'Caf' . "\u{e9}" . ' & Co', 'Caf' . "\u{e9}" . ' &amp; Co', false, 'so is one with an ampersand, stored encoded and posted back decoded'],
        ];
        foreach ($cases as [$saved, $posted, $want, $refused, $description]) {
            $GLOBALS['__twoinc_test_options'] = [];
            $gateway = self::save_gateway(true);
            $gateway->init_form_fields();
            $option_key = $gateway->get_option_key();
            $GLOBALS['__twoinc_test_options'][$option_key] = ['vendor_name' => $saved, 'title' => 'stored title'];
            $gateway->init_settings();
            $GLOBALS['__twoinc_test_admin_messages'] = [];
            $GLOBALS['__twoinc_test_admin_errors'] = [];
            $gateway->test_post_data = [
                $gateway->get_field_key('vendor_name') => $posted,
                $gateway->get_field_key('title') => 'edited title',
                $gateway->get_field_key('payment_terms_days') => ['30'],
            ];
            $gateway->process_admin_options();
            $after = get_option($option_key, []);
            TinyAssert::same($want, $after['vendor_name'] ?? null, $description);
            TinyAssert::same('edited title', $after['title'] ?? null, $description . ': other fields still save');
            $errors = implode("\n", $GLOBALS['__twoinc_test_admin_errors']);
            TinyAssert::same($refused, strpos($errors, 'Enter a vendor name of at most 255 characters') !== false, $description . ": errors [$errors]");
        }
    }

    /** The key field renders empty, with a note while a key is saved (TWO-27109). */
    private static function testTheSavedKeyNeverReachesTheSettingsPage(): void
    {
        foreach ([['secret-key-1234', true, 'a saved key is noted, not shown'], ['', false, 'no key, no note']] as [$key, $noted, $description]) {
            $GLOBALS['__twoinc_test_options'] = [];
            $gateway = self::save_gateway(true);
            $gateway->init_form_fields();
            $GLOBALS['__twoinc_test_options'][$gateway->get_option_key()] = ['api_key' => $key];
            $gateway->init_settings();
            $html = (string) $gateway->generate_api_key_with_verification_html('api_key', $gateway->form_fields['api_key']);
            TinyAssert::true($key === '' || strpos($html, $key) === false, $description . ': the key is not in the page');
            TinyAssert::same($noted, strpos($html, 'A key is saved. Leave this blank to keep it.') !== false, $description);
        }
    }

    /**
     * is_available() / the checkout bootstrap must not fire a live
     * verify_api_key() HTTP call on every evaluation — get_api_key_verification_status()
     * is expected to serve the second call from its transient cache
     * without touching make_request() again.
     */
    private static function testApiKeyVerificationStatusCachedAcrossCallsWithinTtl(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public $options = ['api_key' => 'key'];
            public $responses = [];
            public $make_request_calls = 0;

            public function __construct()
            {
            }

            public function get_twoinc_checkout_host()
            {
                return 'https://api.example';
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function update_option($key, $value = '')
            {
                $this->options[$key] = $value;
                return true;
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                $this->make_request_calls++;
                return array_shift($this->responses);
            }
        };

        $gateway->responses[] = ['response' => ['code' => 200], 'body' => json_encode(['id' => '42', 'short_name' => 'Acme'])];

        $first = $gateway->get_api_key_verification_status();
        TinyAssert::same('ok', $first['status']);
        TinyAssert::same(1, $gateway->make_request_calls);

        $second = $gateway->get_api_key_verification_status();
        TinyAssert::same('ok', $second['status']);
        TinyAssert::same(1, $gateway->make_request_calls); // still 1: served from cache, no second HTTP call

        // A different gateway instance (a fresh api_key => a different
        // cache key) is NOT served from the first instance's cache.
        $other = new class () extends WC_Twoinc {
            public $options = ['api_key' => 'a-different-key'];
            public $responses = [];
            public $make_request_calls = 0;

            public function __construct()
            {
            }

            public function get_twoinc_checkout_host()
            {
                return 'https://api.example';
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function update_option($key, $value = '')
            {
                $this->options[$key] = $value;
                return true;
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                $this->make_request_calls++;
                return array_shift($this->responses);
            }
        };
        $other->responses[] = new WP_Error('http_request_failed', 'timed out');
        $other_status = $other->get_api_key_verification_status();
        TinyAssert::same('unreachable', $other_status['status']);
        TinyAssert::same(1, $other->make_request_calls);
    }

    /**
     * Only a definitive rejection of the stored key (Two said no,
     * or there is no key) takes the gateway off checkout. Every other
     * category is about the service, and an outage must leave a correctly
     * configured shop selling. Drives the real gate off the wire response
     * rather than a primed verdict.
     */
    private static function testOnlyADefinitiveKeyRejectionWithholdsPaymentMethod(): void
    {
        $make_gateway = static function ($response) {
            return new class ($response) extends WC_Twoinc {
                public $options = ['api_key' => 'key'];
                public $enabled = 'yes';
                private $response;

                public function __construct($response)
                {
                    $this->response = $response;
                }

                public function get_twoinc_checkout_host()
                {
                    return 'https://api.example';
                }

                public function get_option($key, $empty_value = null)
                {
                    return $this->options[$key] ?? $empty_value ?? '';
                }

                public function update_option($key, $value = '')
                {
                    $this->options[$key] = $value;
                    return true;
                }

                public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
                {
                    return $this->response;
                }
            };
        };

        // [verify response, category, offered at checkout, why].
        $cases = [
            [['response' => ['code' => 200], 'body' => json_encode(['id' => '42'])], 'ok', true,
                'a verifying key is offered'],
            [['response' => ['code' => 401], 'body' => json_encode([])], 'invalid_key', false,
                'Two rejected the key'],
            [['response' => ['code' => 403], 'body' => json_encode([])], 'invalid_key', false,
                'a 403 is the same rejection'],
            [['response' => ['code' => 503], 'body' => json_encode([])], 'service_error', true,
                'a 5xx says nothing about the key'],
            [new WP_Error('http_request_failed', 'timed out'), 'unreachable', true,
                'an outage must not empty a correctly configured checkout'],
            [['response' => ['code' => 418], 'body' => json_encode([])], 'error', true,
                'a non-2xx that is not a 401/403 is not a rejection of the key'],
        ];

        foreach ($cases as [$response, $category, $available, $description]) {
            $GLOBALS['__twoinc_test_transients'] = [];
            $gateway = $make_gateway($response);
            TinyAssert::same($category, $gateway->get_api_key_verification_status()['status'], $description);
            TinyAssert::same($available, $gateway->is_available(), $description);
        }

        // No key at all is the other definitive rejection, and costs no call.
        $GLOBALS['__twoinc_test_transients'] = [];
        $bare = $make_gateway(['response' => ['code' => 200], 'body' => json_encode(['id' => '42'])]);
        $bare->options['api_key'] = '';
        TinyAssert::same(false, $bare->is_available(), 'no key configured withholds');
    }

    /**
     * is_available() must AND the two independent conditions together: a
     * disabled-but-verified gateway stays hidden (unchanged core
     * behaviour), and an enabled gateway with a verified key is the only
     * combination that is actually available.
     */
    private static function testIsAvailableTrueOnlyWhenEnabledAndVerified(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public $options = ['api_key' => 'key'];
            public $enabled = 'no';

            public function __construct()
            {
            }

            public function get_twoinc_checkout_host()
            {
                return 'https://api.example';
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function update_option($key, $value = '')
            {
                $this->options[$key] = $value;
                return true;
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                return ['response' => ['code' => 200], 'body' => json_encode(['id' => '42', 'available_terms' => [30]])];
            }
        };

        // Verified key, but the merchant has disabled the gateway itself.
        TinyAssert::same(false, $gateway->is_available());

        $gateway->enabled = 'yes';
        $GLOBALS['__twoinc_test_transients'] = [];
        unset($GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_available_terms')]);
        WC_Twoinc::reset_merchant_record_memo();
        TinyAssert::same(true, $gateway->is_available());
    }

    /**
     * A 200 from something that is not Two — a captive portal, a proxy, a
     * maintenance page — carries no merchant record, so it is categorised
     * `error` and not `ok`. that is a statement about
     * what answered, not a rejection of the key, so it no longer withholds.
     * Drives the real gate off the wire response, with a full-record control
     * so the table cannot pass by offering everything.
     */
    private static function testRecordlessOkResponseIsCategorisedButDoesNotWithhold(): void
    {
        $make_gateway = static function ($response) {
            return new class ($response) extends WC_Twoinc {
                public $options = ['api_key' => 'key'];
                public $enabled = 'yes';
                private $response;

                public function __construct($response)
                {
                    $this->response = $response;
                }

                public function get_twoinc_checkout_host()
                {
                    return 'https://api.example';
                }

                public function get_option($key, $empty_value = null)
                {
                    return $this->options[$key] ?? $empty_value ?? '';
                }

                public function update_option($key, $value = '')
                {
                    $this->options[$key] = $value;
                    return true;
                }

                public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
                {
                    return $this->response;
                }
            };
        };

        // [verify endpoint's 200 body, verdict, offered at checkout, why].
        $cases = [
            ['{"id":"42","short_name":"shop","available_terms":[30]}', 'ok', true, 'a full merchant record is a verification'],
            ['{"id":"42","available_terms":[30]}', 'ok', true, 'a record without a short name still resolves the merchant'],
            ['{}', 'error', true, 'a 200 carrying no merchant record is not a rejected key'],
            ['{"short_name":"shop"}', 'error', true, 'a 200 with a short name but no id resolves no merchant, and rejects nothing'],
            ['<html><body>Sign in to continue</body></html>', 'error', true, 'an unreadable 200 is an answer about the service'],
        ];

        foreach ($cases as [$body, $status, $available, $description]) {
            $GLOBALS['__twoinc_test_transients'] = [];
            unset($GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name('merchant_available_terms')]);
            WC_Twoinc::reset_merchant_record_memo();
            $gateway = $make_gateway(['response' => ['code' => 200], 'body' => $body]);
            TinyAssert::same($status, $gateway->get_api_key_verification_status()['status'], $description);
            TinyAssert::same($available, $gateway->is_available(), $description . ' — and the checkout gate must agree');
        }
    }

    /**
     * A valid key with an unresolvable offerable term set offers
     * the tile with an EMPTY term set — the Magento behaviour every platform
     * now aligns on. No term chip renders, no term is sent on the order and
     * the account default applies; an invented term set never reaches the
     * buyer. Drives the real gate end to end: the verify endpoint always
     * succeeds, so only the merchant record varies.
     */
    private static function testUnresolvedMerchantTermsDoNotWithholdPaymentMethod(): void
    {
        $terms_option = WC_Twoinc_Brand::prefixed_name('merchant_available_terms');
        $make_gateway = static function ($record) {
            return new class ($record) extends WC_Twoinc {
                public $options = ['api_key' => 'key', 'merchant_id' => '42'];
                public $enabled = 'yes';
                private $record;

                public function __construct($record)
                {
                    $this->record = $record;
                }

                public function get_twoinc_checkout_host()
                {
                    return 'https://api.example';
                }

                public function get_option($key, $empty_value = null)
                {
                    return $this->options[$key] ?? $empty_value ?? '';
                }

                public function update_option($key, $value = '')
                {
                    $this->options[$key] = $value;
                    return true;
                }

                public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
                {
                    if (strpos($endpoint, 'verify_api_key') !== false) {
                        return ['response' => ['code' => 200], 'body' => json_encode(['id' => '42'])];
                    }
                    if ($this->record === null) {
                        return new WP_Error('http_request_failed', 'unreachable');
                    }
                    return ['response' => ['code' => 200], 'body' => json_encode($this->record)];
                }
            };
        };

        // [cached term list (null = never stored), merchant record (null = fetch fails), terms offered, why].
        $cases = [
            [null, ['id' => '42', 'available_terms' => [14, 30]], [14, 30], 'a resolved term set is offered as it stands'],
            [null, ['id' => '42', 'available_terms' => []], [], 'an account offering no terms offers none'],
            [null, ['id' => '42'], [], 'a record with no term field leaves the set unresolved'],
            [null, null, [], 'an unreachable merchant record leaves the set unresolved'],
            ['[30]', null, [30], 'a cached term set survives a failed refresh'],
            ['{"a":1}', null, [], 'a corrupted cached row resolves no term'],
        ];

        $GLOBALS['__twoinc_test_is_checkout'] = true;
        foreach ($cases as [$cached, $record, $offered, $description]) {
            $GLOBALS['__twoinc_test_transients'] = [];
            foreach (['merchant_record_checked_on', 'merchant_record_attempted_on'] as $stamp) {
                unset($GLOBALS['__twoinc_test_options'][WC_Twoinc_Brand::prefixed_name($stamp)]);
            }
            if ($cached === null) {
                unset($GLOBALS['__twoinc_test_options'][$terms_option]);
            } else {
                $GLOBALS['__twoinc_test_options'][$terms_option] = $cached;
            }
            WC_Twoinc::reset_merchant_record_memo();
            $gateway = $make_gateway($record);
            $gateway->options['payment_terms_days'] = [14, 30];
            TinyAssert::same(true, $gateway->is_available(), $description . ' — the tile is offered either way');
            TinyAssert::same(
                $offered,
                WC_Twoinc_Payment_Terms::get_available_terms($gateway),
                $description . ' — and the term set is what it resolves to, never a preset'
            );

            ob_start();
            (new WC_Twoinc_Checkout($gateway))->inject_cart_details();
            $printed = strpos((string) ob_get_clean(), 'window.twoinc') !== false;
            TinyAssert::same(true, $printed, $description . ' — and the checkout bootstrap must agree');
        }
        unset($GLOBALS['__twoinc_test_is_checkout']);
    }

    /**
     * `window.twoinc` is what the payment-tile bootstrap AND the
     * address-block company-search widget both gate on entirely (see the
     * top-level `if (window.twoinc)` guard in twoinc.js) — so withholding
     * it on a REJECTED key is what stops company search from
     * rendering/enabling itself on an integration that cannot work
     * (TWO-25326 follow-up).
     */
    private static function testCheckoutWindowTwoincSuppressedOnVerificationFailure(): void
    {
        $GLOBALS['__twoinc_test_is_checkout'] = true;

        $make_gateway = static function ($response) {
            return new class ($response) extends WC_Twoinc {
                public $enabled = 'yes';
                public $options = ['api_key' => 'key'];
                private $response;

                public function __construct($response)
                {
                    $this->response = $response;
                }

                public function get_twoinc_checkout_host()
                {
                    return 'https://api.example';
                }

                public function get_option($key, $empty_value = null)
                {
                    return $this->options[$key] ?? $empty_value ?? '';
                }

                public function update_option($key, $value = '')
                {
                    $this->options[$key] = $value;
                    return true;
                }

                public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
                {
                    return $this->response;
                }
            };
        };

        // [verify response, bootstrap printed, why]. an outage keeps
        // company search alive; a rejected key still stands it down.
        $cases = [
            [['response' => ['code' => 401], 'body' => json_encode(['message' => 'invalid'])], false,
                'a rejected key suppresses the bootstrap'],
            [['response' => ['code' => 503], 'body' => '{}'], true,
                'a 5xx still prints it, with a null merchant'],
            [new WP_Error('http_request_failed', 'timed out'), true,
                'an unreachable Two still prints it'],
        ];

        foreach ($cases as [$response, $printed, $description]) {
            $GLOBALS['__twoinc_test_transients'] = [];
            ob_start();
            (new WC_Twoinc_Checkout($make_gateway($response)))->inject_cart_details();
            $output = (string) ob_get_clean();

            TinyAssert::same($printed, strpos($output, 'window.twoinc') !== false, $description);
        }
        unset($GLOBALS['__twoinc_test_is_checkout']);
    }

    /**
     * TWO-27227: a disabled gateway stands company search down. The checkout
     * bootstrap is withheld whatever the key verdict (so neither the tile nor
     * the address-area search mounts), every proxy route and both sole-trader
     * routes refuse before Two is called, and switching the gateway back on
     * restores each.
     */
    private static function testADisabledGatewayStandsCompanySearchDown(): void
    {
        $GLOBALS['__twoinc_test_is_checkout'] = true;
        $make_gateway = static function ($response) {
            return new class ($response) extends WC_Twoinc {
                public $options = ['api_key' => 'key'];
                private $response;

                public function __construct($response)
                {
                    $this->response = $response;
                }

                public function get_twoinc_checkout_host()
                {
                    return 'https://api.example';
                }

                public function get_option($key, $empty_value = null)
                {
                    return $this->options[$key] ?? $empty_value ?? '';
                }

                public function update_option($key, $value = '')
                {
                    $this->options[$key] = $value;
                    return true;
                }

                public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
                {
                    return $this->response;
                }
            };
        };
        $ok = ['response' => ['code' => 200], 'body' => json_encode(['id' => '42'])];
        $rejected = ['response' => ['code' => 401], 'body' => json_encode(['message' => 'invalid'])];

        // [Turn on/off, verify response, bootstrap printed, why].
        $cases = [
            ['yes', $ok, true, 'an enabled gateway with a verified key prints it'],
            ['yes', $rejected, false, 'a rejected key withholds it, as before'],
            ['no', $ok, false, 'a disabled gateway withholds it even with a verified key'],
            ['no', $rejected, false, 'a disabled gateway with a rejected key withholds it'],
        ];
        foreach ($cases as [$enabled, $response, $printed, $description]) {
            $GLOBALS['__twoinc_test_transients'] = [];
            WC_Twoinc::reset_merchant_record_memo();
            $gateway = $make_gateway($response);
            $prints = static function () use ($gateway): bool {
                ob_start();
                (new WC_Twoinc_Checkout($gateway))->inject_cart_details();
                return strpos((string) ob_get_clean(), 'window.twoinc') !== false;
            };

            $gateway->enabled = $enabled;
            TinyAssert::same($printed, $prints(), $description);
            $gateway->enabled = 'yes';
            TinyAssert::same($response === $ok, $prints(), $description . ' (switched back on)');
        }
        unset($GLOBALS['__twoinc_test_is_checkout']);

        // Every proxy route refuses while disabled; the ones that reach Two
        // with no request body call it again once switched back on.
        $_REQUEST = ['q' => 'exampleco', 'country' => 'GB', 'lookup_id' => 'lookup-1'];
        $relays = ['ajax_company_search', 'ajax_company_by_id', 'ajax_supported_countries', 'ajax_payment_terms'];
        foreach (array_merge($relays, ['ajax_order_intent']) as $handler) {
            $GLOBALS['__twoinc_test_transients'] = [];
            $gateway = self::proxyGateway();
            $response = self::runProxyHandler($gateway, $handler, 'no');
            TinyAssert::same(['success' => false, 'data' => 'Gateway unavailable', 'status' => null], $response, "$handler refuses while disabled");
            TinyAssert::same([], $gateway->calls, "$handler reached Two while disabled");

            if (in_array($handler, $relays, true)) {
                self::runProxyHandler($gateway, $handler);
                TinyAssert::same(1, count($gateway->calls), "$handler calls Two again once switched back on");
            }
        }
        $_REQUEST = [];

        // The sole-trader routes reach the registry too.
        $_REQUEST = ['country' => 'GB'];
        foreach (['no' => false, 'yes' => true] as $enabled => $served) {
            $GLOBALS['__twoinc_test_transients'] = [];
            WC_Twoinc_Sole_Trader::reset_cache();
            $gateway = self::tokenMintingGateway(['SOLE_TRADER']);
            $gateway->enabled = $enabled;
            $GLOBALS['__twoinc_test_ajax_json'] = null;
            self::withGatewayInstance($gateway, [WC_Twoinc_Sole_Trader::class, 'ajax_availability']);
            TinyAssert::same($served, $GLOBALS['__twoinc_test_ajax_json']['success'] ?? null, "availability, Turn on/off \"$enabled\"");
            TinyAssert::same($served, $gateway->requests !== [], "availability reaches the registry only when on, Turn on/off \"$enabled\"");
            $gateway->requests = [];
            TinyAssert::same(
                $served,
                self::runTokensHandler($gateway, $enabled)['success'] ?? null,
                "token mint, Turn on/off \"$enabled\""
            );
            TinyAssert::same($served, $gateway->requests !== [], "token mint reaches Two only when on, Turn on/off \"$enabled\"");
        }
        $_REQUEST = [];
    }

    /**
     * A truthy, non-WP_Error response that lacks a 'body' key at all
     * must not fall through to the same null verify_api_key() returns
     * for "not configured" — that would tell an admin to "enter an API
     * key" when one is already configured and a response WAS received,
     * just an unexpected/malformed one.
     */
    private static function testVerifyApiKeyMalformedResponseNotMiscategorizedAsNotConfigured(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public $options = ['api_key' => 'key'];

            public function __construct()
            {
            }

            public function get_twoinc_checkout_host()
            {
                return 'https://api.example';
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                // Truthy, not a WP_Error, but no 'body' key — the
                // malformed/unexpected shape under test.
                return ['response' => ['code' => 503]];
            }
        };

        $result = $gateway->verify_api_key();
        $category = WC_Twoinc::categorize_verification_result($result)['status'];
        TinyAssert::same(false, $category === 'not_configured');
        TinyAssert::same('error', $category);
    }

    /**
     * The settings page's own live re-check (verify_api_key_action()
     * / the AJAX handler, via cache_verification_result()) must feed
     * the SAME cache get_api_key_verification_status() reads, so a
     * merchant who just fixed their key doesn't wait out
     * API_KEY_VERIFICATION_TTL for checkout to notice.
     */
    /** Puts $_GET where WooCommerce puts it for this gateway's settings section. */
    private static function onGatewaySettingsScreen(string $gateway_id): void
    {
        $_GET['tab'] = 'checkout';
        $_GET['section'] = $gateway_id;
    }

    /**
     * Gateway that counts verification calls and records the timeout each was
     * given. $api_key '' models an install with nothing stored; $merchant_id ''
     * one whose identity has never resolved. Return type left off deliberately:
     * the counters live on the anonymous subclass, and a WC_Twoinc annotation
     * would hide them from static analysis.
     */
    private static function verificationCountingGateway(string $api_key = 'key', string $merchant_id = 'mid')
    {
        return new class ($api_key, $merchant_id) extends WC_Twoinc {
            public $options;

            public $make_request_calls = 0;

            public $seen_timeout = null;

            /** Queued make_request() returns; empty means the default 200 with an id. */
            public $responses = [];

            public function __construct($api_key, $merchant_id)
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
                $this->options = ['api_key' => $api_key, 'merchant_id' => $merchant_id];
            }

            public function get_twoinc_checkout_host()
            {
                return 'https://api.example';
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function update_option($key, $value = '')
            {
                $this->options[$key] = $value;
                return true;
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                $this->make_request_calls++;
                $this->seen_timeout = $timeout;
                return array_shift($this->responses)
                    ?: ['response' => ['code' => 200], 'body' => json_encode(['id' => '42'])];
            }
        };
    }

    /**
     * admin_enqueue_scripts fires on EVERY wp-admin request, so an
     * unscoped verification blocked the whole of wp-admin for the duration of
     * one wire call while the API was unreachable. Only the gateway's own
     * settings section may spend a call.
     */
    private static function testSettingsScreenVerificationDoesNotFireOnOtherAdminPages(): void
    {
        $gateway_id = WC_Twoinc_Brand::get('gateway_id');
        $cases = [
            ['woocommerce_page_wc-settings', 'checkout', $gateway_id, 1, "the gateway's own settings section"],
            ['woocommerce_page_wc-settings', 'checkout', strtoupper($gateway_id), 1, 'the same section upper-cased'],
            ['woocommerce_page_wc-settings', 'checkout', 'other-gateway', 0, 'another gateway\'s settings section'],
            ['woocommerce_page_wc-settings', 'shipping', '', 0, 'the shipping settings tab'],
            ['woocommerce_page_wc-settings', '', '', 0, 'the settings page with no tab'],
            ['index.php', 'checkout', $gateway_id, 0, 'the wp-admin dashboard'],
            ['edit.php', '', '', 0, 'the posts list'],
            ['plugins.php', '', '', 0, 'the plugins page'],
            ['woocommerce_page_wc-orders', '', '', 0, 'the WooCommerce orders screen'],
            ['', '', '', 0, 'a hook that passed no page at all'],
        ];

        foreach ($cases as $case) {
            list($hook_suffix, $tab, $section, $expected, $description) = $case;
            $GLOBALS['__twoinc_test_transients'] = [];
            $_GET['tab'] = $tab;
            $_GET['section'] = $section;
            $gateway = self::verificationCountingGateway();
            $gateway->verify_api_key_action($hook_suffix);
            TinyAssert::same($expected, $gateway->make_request_calls, "verification calls on $description");
        }

        // A nested query arg is not a section name, and casting an array to
        // string raises a PHP warning on every admin page load. The call count
        // alone cannot see that, so the handler is what makes it assertable.
        $GLOBALS['__twoinc_test_transients'] = [];
        $_GET['tab'] = 'checkout';
        $_GET['section'] = ['array'];
        $raised = null;
        set_error_handler(static function ($errno, $message) use (&$raised) {
            $raised = $message;
            return true;
        });
        $arrayed = self::verificationCountingGateway();
        $arrayed->verify_api_key_action('woocommerce_page_wc-settings');
        restore_error_handler();
        TinyAssert::same(null, $raised, 'a section posted as an array raises nothing');
        TinyAssert::same(0, $arrayed->make_request_calls, 'and spends no call');

        // WooCommerce's settings router also accepts the gateway's sanitized
        // class name as the section, which older Manage links still use.
        $GLOBALS['__twoinc_test_transients'] = [];
        $by_class = self::verificationCountingGateway();
        $_GET['tab'] = 'checkout';
        $_GET['section'] = sanitize_title(get_class($by_class));
        $by_class->verify_api_key_action('woocommerce_page_wc-settings');
        TinyAssert::same(1, $by_class->make_request_calls, 'verification calls on the sanitized-class-name section');

        unset($_GET['tab'], $_GET['section']);
    }

    /**
     * The cached verdict is written after the call, so it never
     * spared a later page load: every reload of the settings page during an
     * outage paid its own wire call.
     */
    private static function testSettingsScreenVerificationSpendsNoCallWhenTheVerdictIsCached(): void
    {
        $gateway_id = WC_Twoinc_Brand::get('gateway_id');
        self::onGatewaySettingsScreen($gateway_id);

        $first = self::verificationCountingGateway();
        $first->verify_api_key_action('woocommerce_page_wc-settings');
        TinyAssert::same(1, $first->make_request_calls, 'a cold cache pays one call');

        // A separate instance, as a second page load would be, reading the
        // transient the first one wrote.
        $second = self::verificationCountingGateway();
        $second->verify_api_key_action('woocommerce_page_wc-settings');
        TinyAssert::same(0, $second->make_request_calls, 'a warm cache pays none');

        // Nothing stored to verify is not a cache question at all.
        $GLOBALS['__twoinc_test_transients'] = [];
        $unconfigured = self::verificationCountingGateway('');
        $unconfigured->verify_api_key_action('woocommerce_page_wc-settings');
        TinyAssert::same(0, $unconfigured->make_request_calls, 'no stored key pays none');

        unset($_GET['tab'], $_GET['section']);
    }

    /**
     * Only a live check of the STORED key persists merchant_id, so a
     * cache read that honoured the Validate button's 'ok' for a TYPED key left
     * the identity unresolved on the one screen that can heal it.
     */
    private static function testCachedOkStillVerifiesWhileTheMerchantIdIsUnresolved(): void
    {
        $gateway_id = WC_Twoinc_Brand::get('gateway_id');
        self::onGatewaySettingsScreen($gateway_id);
        $key = 'stored-key';

        $cases = [
            [['status' => 'ok', 'code' => 200, 'body' => null], '', 1, "a cached 'ok' with no merchant identity"],
            [['status' => 'error', 'code' => 200, 'body' => null], '', 0, 'a cached recordless 200'],
            [['status' => 'ok', 'code' => 200, 'body' => null], 'mid', 0, "a cached 'ok' with the identity resolved"],
            [['status' => 'unreachable', 'code' => null, 'body' => null], '', 0, 'a cached outage verdict'],
            [['status' => 'invalid_key', 'code' => 401, 'body' => null], '', 0, 'a cached rejection'],
        ];

        foreach ($cases as $case) {
            list($cached, $merchant_id, $expected, $description) = $case;
            $GLOBALS['__twoinc_test_transients'] = [];
            $gateway = self::verificationCountingGateway($key, $merchant_id);
            set_transient(WC_Twoinc_Brand::prefixed_name('api_key_status_' . md5($key)), $cached, 300);

            $gateway->verify_api_key_action('woocommerce_page_wc-settings');
            TinyAssert::same($expected, $gateway->make_request_calls, "verification calls for $description");
        }

        unset($_GET['tab'], $_GET['section']);
    }

    /**
     * An empty id passes isset(), so a 200 carrying one read as 'ok'
     * with nothing to resolve — and the settings screen, which re-verifies
     * precisely while the identity is unresolved, then called on every load
     * with nothing to converge on.
     */
    private static function testAnEmptyMerchantIdIsNoRecordSoTheScreenStopsRetrying(): void
    {
        $cases = [
            [['id' => '42'], 'ok', '42', 'a real merchant id'],
            [['id' => ''], 'error', '', 'an empty merchant id'],
            // Non-empty but falsy in PHP: a truthiness test here would re-verify forever.
            [['id' => 0], 'ok', '0', 'a merchant id of zero'],
            [[], 'error', '', 'no id field at all'],
            [['id' => ['nested']], 'error', '', 'an id that is not a scalar at all'],
        ];

        foreach ($cases as $case) {
            list($body, $expected_status, $expected_stored, $description) = $case;
            $verdict = WC_Twoinc::categorize_verification_result(['body' => $body, 'code' => 200]);
            TinyAssert::same($expected_status, $verdict['status'], "verdict for $description");

            self::onGatewaySettingsScreen(WC_Twoinc_Brand::get('gateway_id'));
            $GLOBALS['__twoinc_test_transients'] = [];
            $gateway = self::verificationCountingGateway('key', '');
            $gateway->responses = [['response' => ['code' => 200], 'body' => json_encode($body)]];
            $gateway->verify_api_key_action('woocommerce_page_wc-settings');
            TinyAssert::same($expected_stored, (string) $gateway->options['merchant_id'], "stored merchant id for $description");

            // The second page load must not call again: either the identity
            // resolved, or the verdict is no longer 'ok'.
            $gateway->responses = [['response' => ['code' => 200], 'body' => json_encode($body)]];
            $gateway->verify_api_key_action('woocommerce_page_wc-settings');
            TinyAssert::same(1, $gateway->make_request_calls, "calls across two page loads for $description");
        }

        // A 200 carrying an empty id must not overwrite an identity that IS
        // resolved — the old write wiped it and dropped every cached
        // derivative with it.
        self::onGatewaySettingsScreen(WC_Twoinc_Brand::get('gateway_id'));
        $GLOBALS['__twoinc_test_transients'] = [];
        $resolved = self::verificationCountingGateway('key', '42');
        $resolved->responses = [['response' => ['code' => 200], 'body' => json_encode(['id' => ''])]];
        $resolved->verify_api_key(null, 10);
        TinyAssert::same('42', (string) $resolved->options['merchant_id'], 'a resolved identity survives an empty id in the answer');

        unset($_GET['tab'], $_GET['section']);
    }

    /**
     * wp_remote_request()'s 30s default stalled the settings page for
     * half a minute against an unreachable API.
     */
    private static function testSettingsScreenVerificationTimeoutIsBoundedForAPageRender(): void
    {
        self::onGatewaySettingsScreen(WC_Twoinc_Brand::get('gateway_id'));
        $gateway = self::verificationCountingGateway();
        $gateway->verify_api_key_action('woocommerce_page_wc-settings');

        TinyAssert::same(WC_Twoinc::ADMIN_API_KEY_VERIFICATION_TIMEOUT, $gateway->seen_timeout);
        TinyAssert::same(true, WC_Twoinc::ADMIN_API_KEY_VERIFICATION_TIMEOUT < 30);

        unset($_GET['tab'], $_GET['section']);
    }

    private static function testAdminLiveVerificationWarmsCheckoutCache(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public $options = ['api_key' => 'key'];
            public $make_request_calls = 0;

            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_twoinc_checkout_host()
            {
                return 'https://api.example';
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function update_option($key, $value = '')
            {
                $this->options[$key] = $value;
                return true;
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                $this->make_request_calls++;
                return ['response' => ['code' => 200], 'body' => json_encode(['id' => '42', 'short_name' => 'Acme'])];
            }
        };

        // Simulates the settings-page load: a fresh, live, uncached check —
        // exactly what verify_api_key_action() does.
        self::onGatewaySettingsScreen($gateway->id);
        $gateway->verify_api_key_action('woocommerce_page_wc-settings');
        TinyAssert::same(1, $gateway->make_request_calls);

        // The checkout-facing cache must already be warm from that — no
        // second HTTP call.
        $status = $gateway->get_api_key_verification_status();
        TinyAssert::same('ok', $status['status']);
        TinyAssert::same(1, $gateway->make_request_calls);
    }

    /**
     * A cache-miss check evaluated inline in a customer-facing request
     * (is_available(), inject_cart_details()) must use a short, explicit
     * timeout — not verify_api_key()'s 30s admin-page default, which would
     * block that page render for up to 30s while Two is unreachable.
     */
    private static function testCachedStatusMissTimeoutIsShortNotAdminDefault(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public $options = ['api_key' => 'key'];
            public $seen_timeout = null;

            public function __construct()
            {
            }

            public function get_twoinc_checkout_host()
            {
                return 'https://api.example';
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function update_option($key, $value = '')
            {
                $this->options[$key] = $value;
                return true;
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                $this->seen_timeout = $timeout;
                return ['response' => ['code' => 200], 'body' => json_encode(['id' => '42'])];
            }
        };

        $gateway->get_api_key_verification_status();
        TinyAssert::same(WC_Twoinc::API_KEY_VERIFICATION_TIMEOUT, $gateway->seen_timeout);
        TinyAssert::same(true, WC_Twoinc::API_KEY_VERIFICATION_TIMEOUT < 30);
    }

    /**
     * Pins the rule that the definitive-rejection categories live in
     * exactly one place. admin.js decides whether to degrade the admin from a
     * flag the verdict carries, so the flag has to come from that predicate —
     * a JS-side list of categories would be the second listing the rule forbids.
     */
    private static function testTheAdminVerdictCarriesTheOneDefinitionOfADefinitiveFailure(): void
    {
        $cases = [
            ['invalid_key', true, 'a rejected key'],
            ['not_configured', true, 'nothing configured to verify'],
            ['unreachable', false, 'an unreachable API'],
            ['service_error', false, 'a service error'],
            ['error', false, 'an unexpected status'],
            ['ok', false, 'a verified key'],
        ];

        foreach ($cases as $case) {
            list($status, $expected, $description) = $case;
            TinyAssert::same($expected, WC_Twoinc::is_definitive_key_failure($status), "definitive verdict for $description");
        }

        // The suite never loads the plugin file, so the wiring is asserted
        // against the source it lives in (as the settings-write guard is).
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/tillit-payment-gateway.php');
        TinyAssert::true(
            strpos($source, "'definitive' => WC_Twoinc::is_definitive_key_failure(\$category['status']),") !== false,
            'the verdict the settings page receives carries the flag, computed by that predicate'
        );

        // Naming a category to pick its notice copy is fine; what the rule
        // forbids is the SET, so no single expression may pair the two.
        $admin_js = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/js/admin.js');
        foreach (preg_split('/\\r?\\n/', $admin_js) as $number => $line) {
            TinyAssert::same(
                false,
                strpos($line, 'invalid_key') !== false && strpos($line, 'not_configured') !== false,
                'admin.js must not re-list the definitive set, line ' . ($number + 1)
            );
        }
    }

    /** The class is the only thing carrying the notice's colour now. */
    private static function testApiKeyNoticeElementCarriesTheClassItsColourComesFrom(): void
    {
        $gateway = self::gateway();
        $gateway->init_form_fields();
        $html = $gateway->generate_api_key_with_verification_html('api_key', ['title' => 'API key']);

        if (preg_match('/<div id="twoinc-merchant-invalid-notice"([^>]*)>/', $html, $m) !== 1) {
            throw new RuntimeException('the api-key field renders no notice element');
        }
        $attributes = $m[1];

        TinyAssert::true(
            strpos($attributes, 'class="twoinc-merchant-notice"') !== false,
            'the notice element carries the class its colour comes from'
        );
        // An inline colour would beat the class in both directions.
        TinyAssert::same(
            false,
            (bool) preg_match('/style="[^"]*color:/', $attributes),
            'and no inline colour that would beat it'
        );
    }

    private static function testApiKeyNoticesCarryTwoProductNameAndStatusPlaceholder(): void
    {
        $notices = self::gateway()->get_api_key_notices();

        TinyAssert::same(
            "Two's API returned a service error (HTTP %s). This is likely temporary on Two's side — try again shortly.",
            $notices['service_error']
        );
        TinyAssert::same(
            "Could not reach Two's API (network or connectivity error). Try again shortly.",
            $notices['unreachable']
        );
        TinyAssert::same('Enter an API key above to enable Two.', $notices['not_configured']);
        TinyAssert::same(
            "Two's API returned an unexpected response (HTTP %s).",
            $notices['unexpected_response']
        );
    }

    private static function testApiKeyNoticesUseOverlayProductNameNotTwo(): void
    {
        // The brand overlay's admin must never be told to contact "Two":
        // the notice copy carries the brand's product name, and the '%s'
        // admin.js substitutes the HTTP status code into must survive the
        // brand interpolation.
        self::useTestbrand();

        $notices = self::gateway()->get_api_key_notices();

        foreach (['service_error', 'unreachable', 'not_configured', 'unexpected_response'] as $key) {
            TinyAssert::true(
                strpos($notices[$key], 'Testbrand') !== false,
                "Notice '$key' must name the overlay brand, got: " . $notices[$key]
            );
            TinyAssert::true(
                strpos($notices[$key], 'Two') === false,
                "Notice '$key' must not name Two, got: " . $notices[$key]
            );
        }

        TinyAssert::same(
            "Testbrand's API returned a service error (HTTP %s). This is likely temporary on Testbrand's side — try again shortly.",
            $notices['service_error']
        );
        TinyAssert::same(
            "Testbrand's API returned an unexpected response (HTTP %s).",
            $notices['unexpected_response']
        );
    }

    private static function testApiKeyNoticeCatalogueWithBadPlaceholdersDegradesNotFatals(): void
    {
        $templates = WC_Twoinc::api_key_notice_templates();
        // A runtime-installed catalogue is not gated by this repo's msgfmt
        // check: translate.wordpress.org imports and Loco-edited .mo files can
        // carry a placeholder the source never had. On PHP 8 sprintf() throws
        // for that, and this runs inside admin_enqueue_scripts — unhandled it
        // would take the whole gateway settings page down.
        $GLOBALS['__twoinc_test_translations'] = [
            // One placeholder more than the source declares.
            $templates['service_error'] => 'Tjenestefeil hos %1$s (HTTP %2$s) — %3$s.',
            // A status placeholder in a template that has none: nothing would
            // substitute it, so this must degrade rather than render a raw %s.
            $templates['unreachable'] => 'Nådde ikke %1$s (HTTP %2$s).',
            // Same shortfall expressed with bare rather than numbered
            // placeholders. (An outright invalid specifier such as a stray
            // "100% klar" is deliberately NOT asserted on: PHP 7.4 silently
            // drops the bad conversion and returns a string where PHP 8
            // throws, so the two supported floors disagree — and a mangled
            // sentence is not the failure this guard exists for.)
            $templates['not_configured'] => 'Skriv inn en nøkkel for %s (%s).',
        ];

        $notices = self::gateway()->get_api_key_notices();

        TinyAssert::same($templates['unverified'], $notices['service_error']);
        TinyAssert::same($templates['unverified'], $notices['unreachable']);
        TinyAssert::same($templates['unverified'], $notices['not_configured']);
        // Only the broken categories degrade; the rest render normally.
        TinyAssert::same(
            "Two's API returned an unexpected response (HTTP %s).",
            $notices['unexpected_response']
        );
        TinyAssert::same('This API key is invalid or has expired.', $notices['invalid_key']);
        // And no degraded notice carries a placeholder nothing will fill.
        foreach ($notices as $key => $notice) {
            if ($key === 'service_error' || $key === 'unexpected_response') {
                continue; // admin.js substitutes the status code into these two
            }
            TinyAssert::true(
                strpos($notice, '%s') === false,
                "the '$key' notice must not reach the admin with an unsubstituted placeholder"
            );
        }
        // And the failure is not swallowed silently. Match the message rather
        // than counting every log line, so an unrelated log cannot satisfy it —
        // and expect one line PER broken category, naming it: four can break at
        // once and a single line naming none of them is not diagnosable.
        TinyAssert::same(3, self::countNoticeMismatchLogs(), 'each broken category must be logged');
        foreach (['service_error', 'unreachable', 'not_configured'] as $key) {
            TinyAssert::same(1, self::countNoticeMismatchLogs($key), "the '$key' failure must name itself");
        }

        // ...but only once per category. These notices are rebuilt on every
        // wp-admin page view and a bad catalogue stays bad, so an unthrottled
        // log would grow without bound.
        self::gateway()->get_api_key_notices();
        self::gateway()->get_api_key_notices();
        TinyAssert::same(3, self::countNoticeMismatchLogs(), 'the mismatch log must be throttled per category');

        // Assert the TRANSIENT, not just the count: a per-request static would
        // satisfy the repeat-call assertion above and still write a line on
        // every wp-admin page view, which is the thing that has to stop. The
        // transient is the only observable difference between the two.
        foreach (['service_error', 'unreachable', 'not_configured'] as $key) {
            TinyAssert::true(
                (bool) get_transient(WC_Twoinc_Brand::prefixed_name('notice_format_logged_' . $key)),
                "the '$key' log must be throttled by a transient that outlives the request"
            );
        }
        // A category whose translation is fine must not be throttled — that
        // would suppress its first real failure.
        TinyAssert::same(
            false,
            get_transient(WC_Twoinc_Brand::prefixed_name('notice_format_logged_unexpected_response'))
        );
    }

    private static function countNoticeMismatchLogs(string $category = ''): int
    {
        $needle = $category === ''
            ? 'does not match the source placeholders'
            : 'the "' . $category . '" API key notice does not match';

        return count(array_filter(
            $GLOBALS['__twoinc_test_logs'],
            static function ($entry) use ($needle) {
                return strpos($entry['message'] ?? '', $needle) !== false;
            }
        ));
    }

    private static function testApiKeyNoticeDroppingTheStatusPlaceholderDegrades(): void
    {
        $templates = WC_Twoinc::api_key_notice_templates();
        // vsprintf accepts a format string that uses fewer arguments than it is
        // given, so a translation that simply omits the status placeholder
        // formats cleanly — and the notice loses the HTTP status code, the one
        // detail that tells an admin which failure they are looking at. There is
        // no error to catch here; only the missing placeholder reveals it.
        $GLOBALS['__twoinc_test_translations'] = [
            $templates['service_error'] => 'Tjenestefeil hos %1$s. Prøv igjen snart.',
        ];

        $notices = self::gateway()->get_api_key_notices();

        TinyAssert::same($templates['unverified'], $notices['service_error']);
        TinyAssert::same(1, self::countNoticeMismatchLogs('service_error'));
        // A translation that KEEPS the placeholder is untouched.
        TinyAssert::same(
            "Two's API returned an unexpected response (HTTP %s).",
            $notices['unexpected_response']
        );
        TinyAssert::same(0, self::countNoticeMismatchLogs('unexpected_response'));
    }

    private static function testApiKeyNoticesNeverShipAnUnfillablePlaceholder(): void
    {
        $templates = WC_Twoinc::api_key_notice_templates();
        // The three notices the plugin does not format, and the fallback the
        // degraded path returns, are all translated strings too — nothing
        // downstream substitutes into them, so a catalogue that invented a
        // specifier would otherwise print it verbatim at the admin. Covers the
        // shapes str_replace('%s') alone would have missed.
        $GLOBALS['__twoinc_test_translations'] = [
            $templates['invalid_key'] => 'Nøkkelen er ugyldig %s.',
            $templates['request_failed'] => 'Kunne ikke fullføre %1$s.',
            $templates['unverified'] => 'Kunne ikke verifisere %d.',
        ];

        $notices = self::gateway()->get_api_key_notices();

        TinyAssert::same('Nøkkelen er ugyldig .', $notices['invalid_key']);
        TinyAssert::same('Kunne ikke fullføre .', $notices['request_failed']);
        TinyAssert::same('Kunne ikke verifisere .', $notices['unverified']);

        // An escaped percent and a literal percent in prose both survive on the
        // notices the plugin does not format at all.
        $GLOBALS['__twoinc_test_translations'] = [
            $templates['invalid_key'] => 'Bare 100% av nøklene, 50%% av tiden.',
        ];
        TinyAssert::same(
            'Bare 100% av nøklene, 50%% av tiden.',
            self::gateway()->get_api_key_notices()['invalid_key']
        );

        // The two status-free categories ARE formatted, and formatting
        // UNescapes '%%s' into a literal '%s'. Nothing downstream substitutes
        // into those two — admin.js only fills the status code in the other
        // two — so it would render verbatim at the admin unless the formatted
        // result is stripped as well.
        $GLOBALS['__twoinc_test_translations'] = [
            $templates['unreachable'] => 'Nådde ikke %1$s (%%s).',
            $templates['not_configured'] => 'Skriv inn en nøkkel for %1$s (%%d).',
        ];
        $notices = self::gateway()->get_api_key_notices();
        TinyAssert::same('Nådde ikke Two ().', $notices['unreachable']);
        TinyAssert::same('Skriv inn en nøkkel for Two ().', $notices['not_configured']);
    }

    private static function testApiKeyNoticeCopyIsTranslatedInEveryLocale(): void
    {
        $languages = dirname(__DIR__, 2) . '/languages/';

        // Read the msgids off the live source rather than retyping them: the
        // regression this exists to catch is the copy being reworded without
        // the catalogues being regenerated, and a hardcoded copy of the
        // literal cannot see that. __() is stubbed to identity here, so
        // api_key_notice_templates() carries the untranslated source strings.
        $msgids = WC_Twoinc::api_key_notice_templates();
        // The four brand-bearing entries are the point of TWO-25326's fix; the
        // other three carry no placeholder and are checked alongside them.
        foreach (['service_error', 'unreachable', 'not_configured', 'unexpected_response'] as $key) {
            TinyAssert::true(
                strpos($msgids[$key], '%') !== false,
                "the '$key' msgid must carry a placeholder for the brand, not a hardcoded product name"
            );
            TinyAssert::true(
                strpos($msgids[$key], 'Two') === false,
                "the '$key' msgid must not hardcode a product name"
            );
        }

        $pot = file_get_contents($languages . 'twoinc-payment-gateway.pot');
        foreach ($msgids as $key => $msgid) {
            // The length floor is load-bearing: a degenerate short msgid would
            // make every strpos() below vacuously true.
            TinyAssert::true(
                is_string($msgid) && strlen($msgid) > 20,
                "the '$key' notice must carry copy to translate"
            );
            TinyAssert::true(
                strpos($pot, $msgid) !== false,
                "the .pot is missing the '$key' API-key notice msgid — regenerate it"
            );
        }

        // One recognisable fragment per locale is enough: the msgid assertion
        // pins the lookup, and a fragment survives any later rewording of the
        // rest of the sentence.
        $fragments = [
            'nb_NO' => ['returnerte en tjenestefeil', 'Kunne ikke nå API-et til %s'],
            'nl_NL' => ['gaf een servicefout terug', 'Kon de API van %s niet bereiken'],
            'sv_SE' => ['returnerade ett tjänstefel', 'Det gick inte att nå API:et för %s'],
        ];

        foreach ($fragments as $locale => $expected) {
            $mo = file_get_contents($languages . 'twoinc-payment-gateway-' . $locale . '.mo');
            foreach ($msgids as $key => $msgid) {
                // A msgid that has drifted from the source literal misses the
                // lookup and renders English however good the msgstr is. __()
                // is stubbed to identity here, so nothing else can see that.
                TinyAssert::true(
                    strpos($mo, $msgid) !== false,
                    "compiled $locale msgid for '$key' has drifted from the source literal "
                        . '(recompile with msgfmt after editing the .po?)'
                );
            }
            foreach ($expected as $fragment) {
                TinyAssert::true(
                    strpos($mo, $fragment) !== false,
                    "compiled $locale catalogue is missing the API-key notice copy — "
                        . 'that shop would render English'
                );
            }
        }
    }

    /**
     * "Checking availability" is now VISIBLE buyer-facing copy on every
     * checkout, so an untranslated catalogue is now a visible English string
     * on a Norwegian, Dutch or Swedish shop rather than a screen-reader-only
     * one. Same shape as the API-key notice check above and for the same
     * reason: the msgid is read back off the rendered markup rather than
     * retyped, so rewording the sentence without regenerating the catalogues
     * fails here instead of shipping.
     */
    private static function testIntentLoaderCopyIsTranslatedInEveryLocale(): void
    {
        $languages = dirname(__DIR__, 2) . '/languages/';
        $msgid = 'Checking availability';

        // __() is stubbed to identity in this suite, so the rendered markup
        // carries the untranslated source string — which is the msgid the
        // catalogues have to match exactly.
        TinyAssert::true(
            strpos(self::gateway()->build_payment_description(), '>' . $msgid . '<') !== false,
            'the loader sentence has been reworded — update this msgid and the catalogues with it'
        );

        TinyAssert::true(
            strpos((string) file_get_contents($languages . 'twoinc-payment-gateway.pot'), $msgid) !== false,
            'the .pot is missing the loader sentence — regenerate it'
        );

        // Every locale the plugin ships, discovered rather than listed: a
        // hardcoded list silently exempts a catalogue added later.
        $expected = [
            'nb_NO' => 'Sjekker tilgjengelighet',
            'nl_NL' => 'Beschikbaarheid controleren',
            'sv_SE' => 'Kontrollerar tillgänglighet',
            'es_ES' => 'Comprobando disponibilidad',
        ];
        $catalogues = glob($languages . 'twoinc-payment-gateway-*.po');
        TinyAssert::true($catalogues !== false && $catalogues !== [], 'no .po catalogues found at all');
        $visited = [];
        foreach ($catalogues as $po) {
            preg_match('/twoinc-payment-gateway-(.+)\.po$/', $po, $m);
            $locale = $m[1];
            $visited[] = $locale;
            TinyAssert::true(
                isset($expected[$locale]),
                "locale $locale has no expected loader translation in this test — add one"
            );

            // PAIRING, not two independent searches. Searching the catalogue
            // for the msgid and for the translation separately passes when the
            // translation is attached to some OTHER msgid, and that shop then
            // renders the wrong sentence. Read the msgstr that actually
            // follows this msgid.
            TinyAssert::same(
                $expected[$locale],
                self::poTranslation((string) file_get_contents($po), $msgid),
                "the $locale catalogue does not pair the loader sentence with its translation"
            );

            // No assertion on the compiled .mo here. The obvious one — two
            // independent strpos over the binary — has exactly the non-pairing
            // flaw the .po check above was fixed for: it passes with this msgid's
            // own msgstr empty and the expected text belonging to a different
            // entry. .github/scripts/check-catalogues.sh already decodes every .mo
            // with msgunfmt and diffs it against its .po, so "the .po is right"
            // plus that gate IS "the .mo is right" — and that is a real gate
            // rather than a substring search over binary.
        }

        // Prove the DISCOVERY, not just the loop body. The glob exists so a catalogue
        // added later cannot be silently exempted — but nothing asserted which
        // locales it actually found, so narrowing it to a single hardcoded filename
        // passed identically, which is the exact failure the glob was introduced to
        // prevent.
        sort($visited);
        $wanted = array_keys($expected);
        sort($wanted);
        TinyAssert::same(
            implode(',', $wanted),
            implode(',', $visited),
            'the catalogue discovery did not visit every locale this plugin ships'
        );
    }

    private static function testBusyRetryCopyIsTranslatedInEveryLocale(): void
    {
        $languages = dirname(__DIR__, 2) . '/languages/';
        $msgid = 'We could not complete that just now. Please wait a moment and try again.';

        TinyAssert::true(
            strpos(self::gateway()->build_payment_description(), '>' . $msgid . '<') !== false,
            'the busy-retry sentence has been reworded — update this msgid and the catalogues with it'
        );

        TinyAssert::true(
            strpos((string) file_get_contents($languages . 'twoinc-payment-gateway.pot'), $msgid) !== false,
            'the .pot is missing the busy-retry sentence — regenerate it'
        );

        $expected = [
            'nb_NO' => 'Dette kunne ikke fullføres akkurat nå. Vent litt og prøv igjen.',
            'nl_NL' => 'Dit kon niet worden voltooid. Probeer het zo weer opnieuw.',
            'sv_SE' => 'Det gick inte att slutföra detta just nu. Vänta en stund och försök igen.',
            'es_ES' => 'No se pudo completar esto en este momento. Espere un momento y vuelva a intentarlo.',
        ];
        $catalogues = glob($languages . 'twoinc-payment-gateway-*.po');
        TinyAssert::true($catalogues !== false && $catalogues !== [], 'no .po catalogues found at all');
        $visited = [];
        foreach ($catalogues as $po) {
            preg_match('/twoinc-payment-gateway-(.+)\.po$/', $po, $m);
            $locale = $m[1];
            $visited[] = $locale;
            TinyAssert::true(
                isset($expected[$locale]),
                "locale $locale has no expected busy-retry translation in this test — add one"
            );
            TinyAssert::same(
                $expected[$locale],
                self::poTranslation((string) file_get_contents($po), $msgid),
                "the $locale catalogue does not pair the busy-retry sentence with its translation"
            );
        }

        sort($visited);
        $wanted = array_keys($expected);
        sort($wanted);
        TinyAssert::same(
            implode(',', $wanted),
            implode(',', $visited),
            'the catalogue discovery did not visit every locale this plugin ships'
        );
    }

    /**
     * The refusal a buyer meets when no company has been selected. Weaker than
     * the loader-copy check above, which reads its msgid off rendered markup:
     * this sentence lives in a submit branch, so the msgid is retyped here and
     * the call site is asserted to still spell it that way. Rewording it
     * without the catalogues therefore fails here rather than shipping English
     * to a Norwegian, Dutch or Swedish shop.
     */
    private static function testCompanyRequiredCopyIsTranslatedInEveryLocale(): void
    {
        $languages = dirname(__DIR__, 2) . '/languages/';
        $msgid = 'Please select your company before paying with %s.';

        TinyAssert::true(
            strpos(
                (string) file_get_contents(dirname(__DIR__, 2) . '/class/WC_Twoinc.php'),
                "__('" . $msgid . "', 'twoinc-payment-gateway')"
            ) !== false,
            'the company-required sentence has been reworded — update this msgid and the catalogues with it'
        );

        TinyAssert::true(
            strpos((string) file_get_contents($languages . 'twoinc-payment-gateway.pot'), $msgid) !== false,
            'the .pot is missing the company-required sentence — regenerate it'
        );

        $expected = [
            'nb_NO' => 'Velg selskapet ditt før du betaler med %s.',
            'nl_NL' => 'Selecteer uw bedrijf voordat u betaalt met %s.',
            'sv_SE' => 'Välj ditt företag innan du betalar med %s.',
            'es_ES' => 'Seleccione su empresa antes de pagar con %s.',
        ];
        $catalogues = glob($languages . 'twoinc-payment-gateway-*.po');
        TinyAssert::true($catalogues !== false && $catalogues !== [], 'no .po catalogues found at all');
        $visited = [];
        foreach ($catalogues as $po) {
            preg_match('/twoinc-payment-gateway-(.+)\.po$/', $po, $m);
            $locale = $m[1];
            $visited[] = $locale;
            TinyAssert::true(
                isset($expected[$locale]),
                "locale $locale has no expected company-required translation in this test — add one"
            );

            TinyAssert::same(
                $expected[$locale],
                self::poTranslation((string) file_get_contents($po), $msgid),
                "the $locale catalogue does not pair the company-required sentence with its translation"
            );
        }

        sort($visited);
        $wanted = array_keys($expected);
        sort($wanted);
        TinyAssert::same(
            implode(',', $wanted),
            implode(',', $visited),
            'the catalogue discovery did not visit every locale this plugin ships'
        );
    }

    /**
     * Direct cases for poTranslation(), which every safety property in its docblock
     * needed and none had: all eight mutations of that parser survived the suite
     * (found by mutation, not by reading).
     *
     * The live catalogues cannot exercise any of this — they contain no fuzzy entry,
     * no msgctxt, no plural and no CRLF — which is exactly why the parser's own
     * docblock said the fuzzy case was "latent today". Latent is not covered.
     * Inline .po fixtures instead, one per property.
     */
    private static function testPoTranslationParserRejectsWhatItMustReject(): void
    {
        $entry = "#: class/WC_Twoinc.php\nmsgid \"Checking availability\"\nmsgstr \"Sjekker\"\n";

        TinyAssert::same(
            'Sjekker',
            self::poTranslation("\n" . $entry, 'Checking availability'),
            'the plain case must resolve, or every rejection below is vacuous'
        );

        // A fuzzy entry is not a translation: msgfmt drops it from the .mo, so the
        // shop renders English. check-catalogues.sh cannot see it either — msgfmt
        // drops fuzzy from BOTH sides of its diff.
        TinyAssert::same(
            '',
            self::poTranslation("\n#, fuzzy\n" . $entry, 'Checking availability'),
            'a fuzzy entry must not count as a translation'
        );
        // Flag lists carry more than one entry.
        TinyAssert::same(
            '',
            self::poTranslation("\n#, php-format, fuzzy\n" . $entry, 'Checking availability'),
            'fuzzy must be found inside a multi-flag list'
        );
        // ...but a non-fuzzy flag must NOT reject, or the guard is just "reject any
        // flagged entry".
        TinyAssert::same(
            'Sjekker',
            self::poTranslation("\n#, php-format\n" . $entry, 'Checking availability'),
            'a non-fuzzy flag must not reject the entry'
        );

        // A msgctxt entry is a DIFFERENT message; __() with no context resolves the
        // context-less one, so matching this would report a translation the shop
        // never renders.
        TinyAssert::same(
            '',
            self::poTranslation(
                "\n#: class/WC_Twoinc.php\nmsgctxt \"admin\"\nmsgid \"Checking availability\"\nmsgstr \"Sjekker\"\n",
                'Checking availability'
            ),
            'a msgctxt-scoped entry must not be matched'
        );

        // CRLF, so a Windows checkout parses identically rather than mysteriously
        // returning ''. TWO entries separated by a blank line, deliberately: with one
        // entry the ENTRY splitter never has to match a blank line at all, and
        // narrowing it from `\R` to `\n` survived a single-entry fixture (found by
        // mutation).
        $other = "#: class/WC_Twoinc.php\nmsgid \"Something else\"\nmsgstr \"Noe annet\"\n";
        TinyAssert::same(
            'Sjekker',
            self::poTranslation(
                str_replace("\n", "\r\n", "\n" . $other . "\n" . $entry),
                'Checking availability'
            ),
            'a CRLF catalogue must parse the same as LF, across an entry boundary'
        );
        // And the LF equivalent, so the assertion above is about line endings rather
        // than about which entry is found.
        TinyAssert::same(
            'Sjekker',
            self::poTranslation("\n" . $other . "\n" . $entry, 'Checking availability'),
            'the second entry of a multi-entry catalogue must be found'
        );

        // A plural entry has no single msgstr; yielding '' fails the caller loudly
        // rather than half-reading it.
        TinyAssert::same(
            '',
            self::poTranslation(
                "\nmsgid \"Checking availability\"\nmsgid_plural \"Checking\"\nmsgstr[0] \"Sjekker\"\n",
                'Checking availability'
            ),
            'a plural entry must not be half-read'
        );

        // First occurrence wins, so a continuation line cannot overwrite the field
        // it continues.
        TinyAssert::same(
            'first',
            self::poTranslation(
                "\nmsgid \"Checking availability\"\nmsgstr \"first\"\nmsgstr \"second\"\n",
                'Checking availability'
            ),
            'the first msgstr must win'
        );

        // Escapes survive the round trip both ways: a quote in the msgid is matched
        // through addcslashes, and one in the msgstr comes back unescaped.
        TinyAssert::same(
            'He said "hi"',
            self::poTranslation(
                "\nmsgid \"Say \\\"hi\\\"\"\nmsgstr \"He said \\\"hi\\\"\"\n",
                'Say "hi"'
            ),
            'escaped quotes must round-trip in both msgid and msgstr'
        );

        // A msgid that is a PREFIX of this one must not match it, and vice versa.
        TinyAssert::same(
            '',
            self::poTranslation("\nmsgid \"Checking\"\nmsgstr \"Sjekker\"\n", 'Checking availability'),
            'a shorter msgid must not match a longer one'
        );
    }

    /**
     * Gateway whose outbound calls reach the real make_request(), so the
     * headers on the wire are what a test reads. `$options` seeds the
     * settings the header assembly consults.
     */
    private static function firewallGateway(array $options)
    {
        return new class ($options) extends WC_Twoinc {
            public $options;

            public function __construct(array $options)
            {
                $this->options = $options;
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_twoinc_checkout_host()
            {
                return 'https://api.example';
            }

            public function get_option($key, $empty_value = null)
            {
                return $this->options[$key] ?? $empty_value ?? '';
            }

            public function get_merchant_id()
            {
                return 'merchant-from-settings';
            }
        };
    }

    /** The headers make_request() actually put on the wire. */
    private static function sentHeaders(): array
    {
        $calls = $GLOBALS['__twoinc_test_http_calls'] ?? [];
        TinyAssert::true($calls !== [], 'no outbound request was made at all');
        return $calls[count($calls) - 1]['args']['headers'] ?? [];
    }

    private static function testCustomHeadersFieldIsARepeatableTable(): void
    {
        $gateway = self::firewallGateway([]);
        $gateway->init_form_fields();
        $keys = array_keys($gateway->form_fields);
        $field = $gateway->form_fields['custom_headers'] ?? [];

        TinyAssert::same('two_custom_headers', $field['type'] ?? null);
        TinyAssert::same('Custom request headers', $field['title'] ?? null);
        TinyAssert::same([], $gateway->get_custom_headers(), 'an unconfigured table yields no rows');
        // WC_Settings_API renders form_fields in array order, so this pins the
        // table's position in the Diagnostics group, next to trusted_proxies.
        TinyAssert::same(
            array_search('trusted_proxies', $keys, true) + 1,
            array_search('custom_headers', $keys, true),
            'the header table must render directly beneath trusted proxies, in Diagnostics'
        );
        // The two keys it replaced must be gone, not merely unrendered.
        TinyAssert::same(false, array_key_exists('firewall_token', $gateway->form_fields));
        TinyAssert::same(false, array_key_exists('firewall_token_browser', $gateway->form_fields));
    }

    /**
     * admin.js appends rows by cloning this markup's naming scheme, so the
     * input names and the row class are a contract between the two.
     */
    private static function testCustomHeadersRenderMarkupIsTheAdminJsContract(): void
    {
        $gateway = self::firewallGateway(['custom_headers' => [
            ['name' => 'X-WAF-TOKEN', 'value' => 'waf-token-1', 'send_from_browser' => 'yes'],
            ['name' => 'X-Tenant', 'value' => 'tenant-7', 'send_from_browser' => 'no'],
        ]]);
        $gateway->init_form_fields();
        $html = $gateway->generate_two_custom_headers_html('custom_headers', []);
        $field_key = $gateway->get_field_key('custom_headers');

        $needles = [
            'class="widefat twoinc-custom-headers"',
            'twoinc-custom-header-row',
            'twoinc-custom-header-add',
            'twoinc-custom-header-remove',
            $field_key . '[0][name]',
            $field_key . '[0][value]',
            $field_key . '[0][send_from_browser]',
            $field_key . '[1][name]',
        ];
        foreach ($needles as $needle) {
            TinyAssert::true(strpos($html, $needle) !== false, "the render must carry $needle");
        }
        TinyAssert::same(2, substr_count($html, 'twoinc-custom-header-row'), 'one row per stored header');
        // Only the flagged row is pre-ticked: a stored 'no' must not read as truthy.
        TinyAssert::same(1, substr_count($html, 'checked="checked"'));
        TinyAssert::true(strpos($html, 'value="waf-token-1"') !== false);
        // The per-row security caveat the old single field carried.
        TinyAssert::true(
            strpos($html, 'published to the buyer&#039;s browser and may be read by anyone') !== false,
            'the render must keep the browser-publication warning'
        );
    }

    private static function testCustomHeadersBrowserWarningAndTrustedProxiesHelpTextIsExact(): void
    {
        $gateway = self::firewallGateway([]);
        $gateway->init_form_fields();
        $html = $gateway->generate_two_custom_headers_html('custom_headers', []);

        TinyAssert::true(
            strpos($html, 'Tick &quot;Also send from browser&quot; only if your IT administrator requires the header on calls from the buyer&#039;s browser as well as those from your server. Its value will be published to the buyer&#039;s browser and may be read by anyone.') !== false,
            'the browser-flag warning copy must be exact'
        );
        TinyAssert::same(
            'Addresses of your own reverse proxies, load balancers or CDN egress, as IPs or CIDR ranges, separated by commas or new lines. These IP addresses will be exempt from rate limiting.',
            $gateway->form_fields['trusted_proxies']['description'] ?? null
        );
    }

    private static function testCustomHeadersHelpTextUsesOverlayProductNameNotTwo(): void
    {
        self::useTestbrand();

        $gateway = self::firewallGateway([]);
        $gateway->init_form_fields();
        $description = $gateway->form_fields['custom_headers']['description'] ?? '';

        TinyAssert::true(
            strpos($description, WC_Twoinc_Brand::get('product_name')) !== false,
            'the header-table help text must name the overlay brand'
        );
        TinyAssert::same(false, strpos($description, 'Two API') !== false);
    }

    private static function testCustomHeadersCopyIsTranslatedInEveryLocale(): void
    {
        $languages = dirname(__DIR__, 2) . '/languages/';
        $gateway = self::firewallGateway([]);
        $gateway->init_form_fields();
        // Read off the live field: the regression this catches is the source
        // copy being edited without the catalogues following, which a retyped
        // literal here cannot see. __() is identity in this suite.
        $cases = [
            [
                $gateway->form_fields['custom_headers']['title'] ?? '',
                'Custom request headers',
                [
                    'nb_NO' => 'Egendefinerte forespørselsheadere',
                    'nl_NL' => 'Aangepaste verzoekheaders',
                    'sv_SE' => 'Anpassade begäranshuvuden',
                ],
                'header-table title',
            ],
            [
                'Also send from browser',
                'Also send from browser',
                [
                    'nb_NO' => 'Send også fra nettleseren',
                    'nl_NL' => 'Ook vanuit de browser verzenden',
                    'sv_SE' => 'Skicka även från webbläsaren',
                ],
                'browser-flag column label',
            ],
            [
                'The value of "%s" must be printable ASCII text and cannot be blank.',
                'The value of "%s" must be printable ASCII text and cannot be blank.',
                [
                    'nb_NO' => 'Verdien til "%s" må være skrivbar ASCII-tekst og kan ikke være tom.',
                    'nl_NL' => 'De waarde van "%s" moet afdrukbare ASCII-tekst zijn en mag niet leeg zijn.',
                    'sv_SE' => 'Värdet för "%s" måste vara skrivbar ASCII-text och får inte vara tomt.',
                ],
                'rejected-header-value message',
            ],
            [
                'This row is not being sent, and the settings cannot be saved until it is corrected or removed.',
                'This row is not being sent, and the settings cannot be saved until it is corrected or removed.',
                [
                    'nb_NO' => 'Denne raden sendes ikke, og innstillingene kan ikke lagres før den er rettet eller fjernet.',
                    'nl_NL' => 'Deze rij wordt niet verzonden en de instellingen kunnen niet worden opgeslagen totdat deze is gecorrigeerd of verwijderd.',
                    'sv_SE' => 'Denna rad skickas inte och inställningarna kan inte sparas förrän den har rättats eller tagits bort.',
                ],
                'dropped-row notice',
            ],
            [
                'This entry contains characters this field cannot hold, so it is not shown and is not being sent. Enter it again.',
                'This entry contains characters this field cannot hold, so it is not shown and is not being sent. Enter it again.',
                [
                    'nb_NO' => 'Denne oppføringen inneholder tegn dette feltet ikke kan holde, så den vises ikke og sendes ikke. Skriv den inn på nytt.',
                    'nl_NL' => 'Deze invoer bevat tekens die dit veld niet kan bevatten, dus hij wordt niet weergegeven en niet verzonden. Voer hem opnieuw in.',
                    'sv_SE' => 'Denna post innehåller tecken som detta fält inte kan hålla, så den visas inte och skickas inte. Skriv in den igen.',
                ],
                'unholdable-entry notice',
            ],
        ];
        foreach ($cases as [$msgid, $source, $expected, $description]) {
            TinyAssert::same($source, $msgid);
            TinyAssert::true(
                strpos(
                    (string) file_get_contents($languages . 'twoinc-payment-gateway.pot'),
                    // A catalogue msgid escapes its quotes; the source string does not.
                    addcslashes($msgid, '"\\')
                ) !== false,
                "the .pot is missing the $description — regenerate it"
            );

            foreach ($expected as $locale => $translation) {
                TinyAssert::same(
                    $translation,
                    self::poTranslation(
                        (string) file_get_contents($languages . 'twoinc-payment-gateway-' . $locale . '.po'),
                        $msgid
                    ),
                    "the $locale catalogue does not pair the $description with its translation"
                );
                // A .po edited without msgfmt renders English however good the
                // msgstr is, and nothing else in the suite would report it.
                TinyAssert::true(
                    strpos(
                        (string) file_get_contents($languages . 'twoinc-payment-gateway-' . $locale . '.mo'),
                        $translation
                    ) !== false,
                    "the compiled $locale catalogue predates the $description — recompile with msgfmt"
                );
            }
        }
    }

    private static function testCustomHeadersAllRowsSentServerSide(): void
    {
        $cases = [
            [[], [], 'an empty table adds no header'],
            [
                [['name' => 'X-WAF-TOKEN', 'value' => 'waf-token-1', 'send_from_browser' => 'no']],
                ['X-WAF-TOKEN' => 'waf-token-1'],
                'a single configured row travels on every call',
            ],
            [
                [
                    ['name' => 'X-WAF-TOKEN', 'value' => 'waf-token-1', 'send_from_browser' => 'no'],
                    ['name' => 'X-Tenant', 'value' => 'tenant-7', 'send_from_browser' => 'yes'],
                    ['name' => 'X-Env', 'value' => 'prod', 'send_from_browser' => 'no'],
                ],
                ['X-WAF-TOKEN' => 'waf-token-1', 'X-Tenant' => 'tenant-7', 'X-Env' => 'prod'],
                'every row is sent server-side, browser flag or not',
            ],
            [
                [['name' => 'X-Punctuation', 'value' => 'a"b\'c\\d e', 'send_from_browser' => 'no']],
                ['X-Punctuation' => 'a"b\'c\\d e'],
                'quotes and backslashes travel exactly as entered',
            ],
        ];
        foreach ($cases as [$rows, $expected, $description]) {
            $GLOBALS['__twoinc_test_http_calls'] = [];
            $gateway = self::firewallGateway(['api_key' => 'key', 'custom_headers' => $rows]);
            $gateway->make_request('/v1/order_intent', ['a' => 1]);
            $headers = self::sentHeaders();

            foreach ($expected as $name => $value) {
                TinyAssert::same($value, $headers[$name] ?? null, $description);
            }
            TinyAssert::same('key', $headers['X-API-Key'] ?? null, $description);
            if ($rows === []) {
                TinyAssert::same(false, array_key_exists('X-WAF-TOKEN', $headers), $description);
            }
        }
    }

    /**
     * Save-time refusal is not enough: the read path composes the request, and
     * a row can arrive around the form (a direct DB edit, another plugin).
     */
    private static function testCustomHeadersReadPathDropsRowsTheFormWouldRefuse(): void
    {
        $GLOBALS['__twoinc_test_http_calls'] = [];
        $gateway = self::firewallGateway(['api_key' => 'real-key', 'custom_headers' => [
            ['name' => 'X-API-Key', 'value' => 'stolen', 'send_from_browser' => 'yes'],
            ['name' => 'content-type', 'value' => 'text/plain', 'send_from_browser' => 'yes'],
            ['name' => 'Host', 'value' => 'evil.example', 'send_from_browser' => 'yes'],
            ['name' => 'Content-Length', 'value' => '0', 'send_from_browser' => 'yes'],
            ['name' => 'X-Forwarded-For', 'value' => '10.0.0.1', 'send_from_browser' => 'yes'],
            ['name' => 'x-real-ip', 'value' => '10.0.0.1', 'send_from_browser' => 'yes'],
            ['name' => 'Two-Delegated-Authority-Token', 'value' => 'forged', 'send_from_browser' => 'yes'],
            ['name' => 'idempotency-key', 'value' => 'forged', 'send_from_browser' => 'yes'],
            ['name' => 'X-IDEMPOTENCY-KEY', 'value' => 'forged', 'send_from_browser' => 'yes'],
            ['name' => 'Connection', 'value' => 'close', 'send_from_browser' => 'yes'],
            ['name' => 'keep-alive', 'value' => 'timeout=5', 'send_from_browser' => 'yes'],
            ['name' => 'PROXY-AUTHENTICATE', 'value' => 'Basic', 'send_from_browser' => 'yes'],
            ['name' => 'Proxy-Authorization', 'value' => 'Basic abc', 'send_from_browser' => 'yes'],
            ['name' => 'TE', 'value' => 'trailers', 'send_from_browser' => 'yes'],
            ['name' => 'trailer', 'value' => 'Expires', 'send_from_browser' => 'yes'],
            ['name' => 'Transfer-Encoding', 'value' => 'chunked', 'send_from_browser' => 'yes'],
            ['name' => 'upgrade', 'value' => 'h2c', 'send_from_browser' => 'yes'],
            ['name' => 'Authorization', 'value' => 'Bearer forged', 'send_from_browser' => 'yes'],
            ['name' => 'COOKIE', 'value' => 'session=1', 'send_from_browser' => 'yes'],
            ['name' => 'X Bad Name', 'value' => 'v', 'send_from_browser' => 'yes'],
            ['name' => '', 'value' => 'v', 'send_from_browser' => 'yes'],
            ['name' => 'X-Unicode', 'value' => 'tøken', 'send_from_browser' => 'yes'],
            ['name' => 'X-Blank', 'value' => '   ', 'send_from_browser' => 'yes'],
            ['name' => 'X-Tenant', 'value' => 'tenant-7', 'send_from_browser' => 'yes'],
        ]]);
        $gateway->make_request('/v1/order_intent', ['a' => 1], 'POST', [], null, 30, 'intent_own');
        $headers = self::sentHeaders();

        TinyAssert::same('real-key', $headers['X-API-Key'] ?? null, 'a stored row must not clobber the API key');
        TinyAssert::same('application/json; charset=utf-8', $headers['Content-Type'] ?? null);
        TinyAssert::same('tenant-7', $headers['X-Tenant'] ?? null, 'the usable row still travels');
        TinyAssert::same('intent_own', $headers['Idempotency-Key'] ?? null, 'a stored row must not replace the Idempotency-Key');
        $dropped_names = [
            'idempotency-key', 'X-IDEMPOTENCY-KEY', 'X Bad Name', 'Host', 'Content-Length', 'X-Forwarded-For', 'x-real-ip', 'X-Unicode', 'X-Blank',
            'Two-Delegated-Authority-Token', 'Connection', 'keep-alive', 'PROXY-AUTHENTICATE',
            'Proxy-Authorization', 'TE', 'trailer', 'Transfer-Encoding', 'upgrade', 'Authorization', 'COOKIE',
        ];
        foreach ($dropped_names as $dropped) {
            TinyAssert::same(false, array_key_exists($dropped, $headers), "$dropped must not reach the request");
        }
        // Nor may a dropped row reach the browser.
        TinyAssert::same(['X-Tenant' => 'tenant-7'], $gateway->get_browser_custom_headers());
    }

    /** Two stored rows differing only in name case would send the header twice. */
    private static function testCustomHeadersReadPathKeepsOnlyTheFirstOfADuplicatePair(): void
    {
        $gateway = self::firewallGateway(['api_key' => 'key', 'custom_headers' => [
            ['name' => 'X-Dup', 'value' => 'first', 'send_from_browser' => 'no'],
            ['name' => 'x-dup', 'value' => 'second', 'send_from_browser' => 'no'],
        ]]);

        TinyAssert::same(
            [['name' => 'X-Dup', 'value' => 'first', 'send_from_browser' => false]],
            $gateway->get_custom_headers()
        );
    }

    /** The override carries only rows the save will keep. */
    private static function testCustomHeadersOverrideCarriesOnlyRowsTheSaveKeeps(): void
    {
        $gateway = self::gateway();
        $gateway->init_form_fields();
        $GLOBALS['__twoinc_test_options'][$gateway->get_option_key()] = [];
        $GLOBALS['__twoinc_test_http_response'] = [
            'response' => ['code' => 200],
            'body' => json_encode(['id' => 'merchant-1', 'short_name' => 'shop']),
        ];
        $gateway->test_post_data = [
            $gateway->get_field_key('api_key') => 'new-key',
            $gateway->get_field_key('custom_headers') => [
                // A duplicate pair: refused whole, so nothing may be borrowed from it.
                0 => ['name' => 'X-Dup', 'value' => 'first'],
                1 => ['name' => 'x-dup', 'value' => 'second'],
            ],
            $gateway->get_field_key('surcharge_tax_treatment') => 'standard',
        ];
        $gateway->process_admin_options();

        TinyAssert::same([], $gateway->get_custom_headers());
    }

    /**
     * The row notice promises "the settings cannot be saved until it is
     * corrected", so no sibling field may slip through either.
     */
    private static function testAnInvalidHeaderTableHaltsTheWholeSave(): void
    {
        $gateway = self::gateway();
        $gateway->init_form_fields();
        $option_key = $gateway->get_option_key();
        $stored = [
            'api_key' => 'old-key',
            'surcharge_tax_treatment' => 'standard',
            'custom_headers' => [['name' => 'X-WAF-TOKEN', 'value' => 'waf-token-1', 'send_from_browser' => 'no']],
        ];
        $GLOBALS['__twoinc_test_options'][$option_key] = $stored;
        $gateway->init_settings();
        $GLOBALS['__twoinc_test_http_response'] = [
            'response' => ['code' => 200],
            'body' => json_encode(['id' => 'merchant-1', 'short_name' => 'shop']),
        ];
        $gateway->test_post_data = [
            $gateway->get_field_key('api_key') => 'new-key',
            $gateway->get_field_key('custom_headers') => [
                0 => ['name' => 'Bad Header!', 'value' => 'waf-token-2'],
            ],
            $gateway->get_field_key('surcharge_tax_treatment') => 'never',
        ];
        $gateway->process_admin_options();

        TinyAssert::same($stored, get_option($option_key, []), 'nothing may persist from a refused save');
        TinyAssert::same([], $GLOBALS['__twoinc_test_http_calls'], 'a refused table must not authenticate the key');
        TinyAssert::same(
            ['"Bad Header!" is not a valid HTTP header name. Use letters, digits and hyphens.'],
            $GLOBALS['__twoinc_test_admin_errors'],
            'the reason must reach the settings-page notice'
        );
    }

    /** Removing every row posts no field key at all, so absence means "cleared". */
    private static function testClearingTheHeaderTableVerifiesTheKeyWithoutIt(): void
    {
        $gateway = self::gateway();
        $gateway->init_form_fields();
        $GLOBALS['__twoinc_test_options'][$gateway->get_option_key()] = [
            'custom_headers' => [['name' => 'X-WAF-TOKEN', 'value' => 'waf-token-1', 'send_from_browser' => 'no']],
        ];
        // Loaded, so a fallback to the stored rows would be visible on the wire.
        $gateway->init_settings();
        $GLOBALS['__twoinc_test_http_calls'] = [];
        $GLOBALS['__twoinc_test_http_response'] = [
            'response' => ['code' => 200],
            'body' => json_encode(['id' => 'merchant-1', 'short_name' => 'shop']),
        ];
        $gateway->test_post_data = [
            $gateway->get_field_key('api_key') => 'new-key',
            $gateway->get_field_key('surcharge_tax_treatment') => 'standard',
        ];
        $gateway->process_admin_options();

        TinyAssert::same(null, self::headerSentTo('/v1/merchant/verify_api_key', 'X-WAF-TOKEN'));
        TinyAssert::same([], get_option($gateway->get_option_key(), [])['custom_headers'] ?? null);
    }

    /**
     * The form must never report a row as travelling that the request assembly
     * drops, and a field it does show must come back exactly as stored.
     */
    private static function testEveryDroppedRowIsMarkedInTheForm(): void
    {
        // [row, fields the form cannot show, "not sent" notices, the pair the
        // browser then submits, why]. The submitted pair is written out per
        // case rather than derived from the rule it checks.
        $cases = [
            [['name' => 'X-WAF-TOKEN', 'value' => 'waf-token-1'], 0, 0, ['X-WAF-TOKEN', 'waf-token-1'], 'a sendable row carries no notice'],
            [['name' => 'X-WAF-TOKEN', 'value' => 'a&b'], 0, 0, ['X-WAF-TOKEN', 'a&b'], 'an ampersand is escaped and comes back intact'],
            [['name' => 'X-WAF-TOKEN', 'value' => 'a"b'], 0, 0, ['X-WAF-TOKEN', 'a"b'], 'as is a quote'],
            // Double-encoded, so the browser shows the entity text itself
            // rather than the character it stands for.
            [['name' => 'X-WAF-TOKEN', 'value' => '&amp;'], 0, 0, ['X-WAF-TOKEN', '&amp;'], 'a named reference is shown, not decoded'],
            [['name' => 'X-WAF-TOKEN', 'value' => '&#038;'], 0, 0, ['X-WAF-TOKEN', '&#038;'], 'nor is a numeric one'],
            [['name' => 'X-WAF-TOKEN', 'value' => '&#128;'], 0, 0, ['X-WAF-TOKEN', '&#128;'], 'nor one a browser remaps and PHP does not'],
            [['name' => 'X-WAF-TOKEN', 'value' => '&#13;'], 0, 0, ['X-WAF-TOKEN', '&#13;'], 'nor one that would otherwise decode to CR'],
            [['name' => '&amp;', 'value' => 'v'], 0, 1, ['&amp;', 'v'], 'the name is shown the same way, and refused for its own reason'],
            [['name' => '', 'value' => ''], 0, 0, ['', ''], 'a wholly blank row is discarded by the save, not refused'],
            [['name' => '', 'value' => '   '], 0, 1, ['', '   '], 'but one holding only whitespace is refused'],
            [['name' => 'X-WAF-TOKEN', 'value' => ''], 0, 1, ['X-WAF-TOKEN', ''], 'an empty value is visibly empty'],
            [['name' => 'X-WAF-TOKEN', 'value' => '   '], 0, 1, ['X-WAF-TOKEN', '   '], 'so is a whitespace-only one'],
            [['name' => 'X-WAF-TOKEN', 'value' => "waf\x7Ftoken"], 0, 1, ['X-WAF-TOKEN', "waf\x7Ftoken"], 'DEL re-posts intact, so the save refuses it'],
            [['name' => 'X-WAF-TOKEN', 'value' => "waf\ttoken"], 0, 1, ['X-WAF-TOKEN', "waf\ttoken"], 'as does a tab'],
            [['name' => 'X-WAF-TOKEN', 'value' => 'tøken'], 0, 1, ['X-WAF-TOKEN', 'tøken'], 'as does a non-ASCII byte'],
            [['name' => 'X Bad Name', 'value' => 'v'], 0, 1, ['X Bad Name', 'v'], 'an unusable name'],
            [['name' => 'Host', 'value' => 'v'], 0, 1, ['Host', 'v'], 'a reserved name'],
            // A one-line input drops these, so the form shows the field empty.
            [['name' => 'X-WAF-TOKEN', 'value' => "waf\r\ntoken"], 1, 1, ['X-WAF-TOKEN', ''], 'a value carrying CRLF cannot be shown'],
            [['name' => 'X-WAF-TOKEN', 'value' => "waf\ntoken"], 1, 1, ['X-WAF-TOKEN', ''], 'nor a bare LF'],
            [['name' => 'X-WAF-TOKEN', 'value' => "waf\0token"], 1, 1, ['X-WAF-TOKEN', ''], 'nor a NUL'],
            [['name' => "X-Foo\r\nBar", 'value' => 'v'], 1, 1, ['', 'v'], 'the name is judged the same way'],
            [['name' => 'Host', 'value' => "a\r\nb"], 1, 1, ['Host', ''], 'a reserved name does not hide an unshowable value'],
            [['name' => '', 'value' => "a\r\nb"], 1, 0, ['', ''], 'blanking a nameless row leaves one the save discards'],
            [['name' => "X-Foo\r\nBar", 'value' => "a\r\nb"], 2, 0, ['', ''], 'as does blanking both fields'],
            // The escape discards a field that is not valid UTF-8.
            [['name' => "X-Foo\xFF", 'value' => 'v'], 1, 1, ['', 'v'], 'invalid UTF-8 in the name'],
            [['name' => 'X-WAF-TOKEN', 'value' => "a\xFFb"], 1, 1, ['X-WAF-TOKEN', ''], 'and in the value'],
            [['name' => "X-Foo\xFF", 'value' => ''], 1, 0, ['', ''], 'a nameless row so blanked is discarded'],
        ];
        foreach ($cases as [$row, $unshowable, $unsendable, $submitted, $why]) {
            $gateway = self::firewallGateway(['custom_headers' => [$row]]);
            $html = $gateway->generate_two_custom_headers_html('custom_headers', []);

            TinyAssert::same($unshowable, substr_count($html, 'twoinc-custom-header-unholdable'), $why);
            TinyAssert::same($unsendable, substr_count($html, 'twoinc-custom-header-unsendable'), $why);

            // What the browser submits, spelled out above, is what the notice
            // has to be true of.
            [$posted_name, $posted_value] = $submitted;
            TinyAssert::same(
                [$posted_name, $posted_value],
                self::renderedPairOf($html),
                "the form must show exactly what the browser will submit: $why"
            );
            $refused = false;
            try {
                $gateway->validate_two_custom_headers_field('custom_headers', [
                    ['name' => addslashes($posted_name), 'value' => addslashes($posted_value)],
                ]);
            } catch (Exception $e) {
                $refused = true;
            }
            // A row the save discards carries no notice; one it refuses does.
            TinyAssert::same($unsendable === 1, $refused, "the notice must match what the save does: $why");

            // Notices sit inside the row's own cells: admin.js removes by row
            // selector, so one emitted as a sibling would be left orphaned.
            TinyAssert::same(3, substr_count($html, '<tr'), $why);
            TinyAssert::same(5, substr_count($html, '<td'), $why);
        }

        // Only the second of a duplicate pair is reported, and only once.
        $gateway = self::firewallGateway(['custom_headers' => [
            ['name' => 'X-Dup', 'value' => 'a'],
            ['name' => 'x-dup', 'value' => 'b'],
        ]]);
        $html = $gateway->generate_two_custom_headers_html('custom_headers', []);
        $why = 'only the second of a duplicate pair is reported';
        TinyAssert::same(1, substr_count($html, 'twoinc-custom-header-unsendable'), $why);
        TinyAssert::same(0, substr_count($html, 'twoinc-custom-header-unholdable'), $why);
        // $seen is claimed by the sending row in one and by the passing row in
        // the other, so the two could disagree on which of the pair is at fault.
        $refused = false;
        try {
            $gateway->validate_two_custom_headers_field('custom_headers', [
                ['name' => 'X-Dup', 'value' => 'a'],
                ['name' => 'x-dup', 'value' => 'b'],
            ]);
        } catch (Exception $e) {
            $refused = true;
        }
        TinyAssert::true($refused, $why);
    }

    /**
     * The name and value a browser would submit from a one-row render: the two
     * value attributes, decoded the way a browser decodes an attribute.
     *
     * @return array{0: string, 1: string}
     */
    private static function renderedPairOf(string $html): array
    {
        preg_match_all('/\[(?:name|value)\]" value="([^"]*)"/', $html, $matches);
        $fields = array_map(function ($attribute) {
            return html_entity_decode($attribute, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }, $matches[1]);
        return [$fields[0] ?? '', $fields[1] ?? ''];
    }

    /** A proxy-supplied trace header is no more trusted than a merchant-entered one. */
    private static function testTraceContextHeaderIsGatedLikeACustomValue(): void
    {
        $cases = [
            ['trace-1/2;o=1', 'trace-1/2;o=1', 'a well-formed trace id travels'],
            ["trace\r\nX-Injected: b", null, 'a CRLF-bearing one is dropped, not sent'],
            ['', null, 'an empty one adds no header'],
        ];
        foreach ($cases as [$supplied, $expected, $description]) {
            $GLOBALS['__twoinc_test_http_calls'] = [];
            $_SERVER['HTTP_X_CLOUD_TRACE_CONTEXT'] = $supplied;
            $gateway = self::firewallGateway(['api_key' => 'key']);
            $gateway->make_request('/v1/order_intent', ['a' => 1]);
            unset($_SERVER['HTTP_X_CLOUD_TRACE_CONTEXT']);

            TinyAssert::same($expected, self::sentHeaders()['HTTP_X_CLOUD_TRACE_CONTEXT'] ?? null, $description);
        }
    }

    private static function testCustomHeadersValidationRefusesUnusableRows(): void
    {
        $cases = [
            [[['name' => 'X Bad Name', 'value' => 'v']], 'not a valid HTTP header name', 'a space is not a token character'],
            [[['name' => 'X-Bad:', 'value' => 'v']], 'not a valid HTTP header name', 'a colon would terminate the name'],
            [[['name' => '', 'value' => 'v']], 'needs a name', 'a value with no name is unusable'],
            [[['name' => 'X-API-Key', 'value' => 'v']], 'is reserved', 'the API key header is the plugin\'s own'],
            [[['name' => 'idempotency-key', 'value' => 'v']], 'is reserved', 'each write composes its own Idempotency-Key'],
            [[['name' => 'X-Idempotency-Key', 'value' => 'v']], 'is reserved', 'nor may a row send the X- form beside it'],
            [[['name' => 'x-IDEMPOTENCY-key', 'value' => 'v']], 'is reserved', 'in any case'],
            [[['name' => 'content-type', 'value' => 'v']], 'is reserved', 'reserved names match case-insensitively'],
            [[['name' => 'Content-Type', 'value' => 'v']], 'is reserved', 'nor does the canonical casing slip through'],
            [[['name' => 'Host', 'value' => 'v']], 'is reserved', 'Host addresses the request itself'],
            [[['name' => 'content-length', 'value' => 'v']], 'is reserved', 'Content-Length is set by the HTTP client'],
            [[['name' => 'Accept', 'value' => 'v']], 'is reserved', 'Accept negotiates the response body'],
            [[['name' => 'Accept-Language', 'value' => 'v']], 'is reserved', 'the locale header is composed from settings'],
            [[['name' => 'Accept-Encoding', 'value' => 'gzip']], 'is reserved', 'the transport negotiates response encoding itself'],
            [[['name' => 'accept-encoding', 'value' => 'gzip']], 'is reserved', 'nor in lower case'],
            [[['name' => 'ACCEPT-ENCODING', 'value' => 'gzip']], 'is reserved', 'nor in upper case'],
            [[['name' => 'Expect', 'value' => '100-continue']], 'is reserved', 'a 100-continue handshake is the transport\'s to negotiate'],
            [[['name' => 'expect', 'value' => '100-continue']], 'is reserved', 'nor in lower case'],
            [[['name' => 'EXPECT', 'value' => '100-continue']], 'is reserved', 'nor in upper case'],
            [[['name' => 'X-Forwarded-For', 'value' => 'v']], 'is reserved', 'a forged client IP must not be settable here'],
            [[['name' => 'x-real-ip', 'value' => 'v']], 'is reserved', 'nor its Nginx-flavoured twin'],
            // Casing varies across the set: the rule is case-insensitive.
            [[['name' => 'Two-Delegated-Authority-Token', 'value' => 'v']], 'is reserved', 'the delegated-authority token is minted, not configured'],
            [[['name' => 'Connection', 'value' => 'v']], 'is reserved', 'a hop-by-hop control belongs to the connection, not the request'],
            [[['name' => 'keep-alive', 'value' => 'v']], 'is reserved', 'hop-by-hop'],
            [[['name' => 'PROXY-AUTHENTICATE', 'value' => 'v']], 'is reserved', 'hop-by-hop'],
            [[['name' => 'Proxy-Authorization', 'value' => 'v']], 'is reserved', 'hop-by-hop'],
            [[['name' => 'TE', 'value' => 'v']], 'is reserved', 'hop-by-hop'],
            [[['name' => 'trailer', 'value' => 'v']], 'is reserved', 'hop-by-hop'],
            [[['name' => 'Transfer-Encoding', 'value' => 'v']], 'is reserved', 'framing is the HTTP client\'s to set'],
            [[['name' => 'upgrade', 'value' => 'v']], 'is reserved', 'hop-by-hop'],
            [[['name' => 'Authorization', 'value' => 'v']], 'is reserved', 'the plugin carries its own credential in X-API-Key'],
            [[['name' => 'COOKIE', 'value' => 'v']], 'is reserved', 'a store cookie has no business on an API call'],
            [[['name' => 'X-Split', 'value' => "a\r\nX-Injected: b"]], 'printable ASCII text', 'CRLF would splice a second header in'],
            [[['name' => 'X-Split', 'value' => "a\nb"]], 'printable ASCII text', 'a bare LF splits the line too'],
            // Without /D on the pattern, $ matches before a trailing newline.
            [[['name' => 'X-Split', 'value' => "ab\n"]], 'printable ASCII text', 'a trailing LF is still a split'],
            [[['name' => 'X-Split', 'value' => "a\rb"]], 'printable ASCII text', 'a bare CR splits the line too'],
            [[['name' => 'X-Nul', 'value' => "a\0b"]], 'printable ASCII text', 'NUL truncates the value downstream'],
            [[['name' => 'X-Tab', 'value' => "a\tb"]], 'printable ASCII text', 'a tab is not a value character'],
            [[['name' => 'X-Unicode', 'value' => 'tøken']], 'printable ASCII text', 'a non-ASCII byte has no unambiguous encoding'],
            [[['name' => 'X-Empty', 'value' => '']], 'printable ASCII text', 'a named row with no value is not usable config'],
            [[['name' => 'X-Blank', 'value' => '   ']], 'printable ASCII text', 'nor one a proxy would trim to nothing'],
            [[['name' => 'HTTP_X_CLOUD_TRACE_CONTEXT', 'value' => 'v']], 'is reserved', 'make_request composes the trace header'],
            [[['name' => 'Host', 'value' => '']], 'is reserved', 'a reserved name is named before its value is judged'],
            [
                [['name' => 'X-Dup', 'value' => 'a'], ['name' => 'x-dup', 'value' => 'b']],
                'listed more than once',
                'two rows differing only in case would silently drop one',
            ],
        ];
        $gateway = self::firewallGateway([]);
        foreach ($cases as [$rows, $needle, $description]) {
            $message = null;
            try {
                $gateway->validate_two_custom_headers_field('custom_headers', $rows);
            } catch (Exception $e) {
                $message = $e->getMessage();
            }
            TinyAssert::true($message !== null, "the save must be refused: $description");
            TinyAssert::true(
                strpos((string) $message, $needle) !== false,
                "the refusal must say why ($description), got: $message"
            );
        }
    }

    private static function testCustomHeadersValidationNormalisesAndDropsBlankRows(): void
    {
        $gateway = self::firewallGateway([]);
        $saved = $gateway->validate_two_custom_headers_field('custom_headers', [
            5  => ['name' => ' X-WAF-TOKEN ', 'value' => 'waf-token-1', 'send_from_browser' => '1'],
            7  => ['name' => '', 'value' => ''],
            9  => ['name' => 'X-Tenant', 'value' => 'tenant-7'],
        ]);

        // Re-indexed from zero: the posted indices are only a grouping key,
        // and admin.js appends rows with sparse ones.
        TinyAssert::same([0, 1], array_keys($saved));
        TinyAssert::same('X-WAF-TOKEN', $saved[0]['name'], 'a pasted name keeps no surrounding space');
        TinyAssert::same('waf-token-1', $saved[0]['value']);
        TinyAssert::same('yes', $saved[0]['send_from_browser']);
        TinyAssert::same('no', $saved[1]['send_from_browser'], 'an unticked checkbox posts nothing at all');

        // A wholly blank row is dropped, not stored as an unnamed header.
        TinyAssert::same(2, count($saved));

        // An absent POST is a deliberate clear: the table always renders, so
        // there is no ambiguity to preserve stored rows through.
        TinyAssert::same([], $gateway->validate_two_custom_headers_field('custom_headers', null));
    }

    /** The value of $name on the request to $endpoint, of every one recorded. */
    private static function headerSentTo(string $endpoint, string $name)
    {
        foreach ($GLOBALS['__twoinc_test_http_calls'] ?? [] as $call) {
            if (strpos((string) $call['url'], $endpoint) !== false) {
                return $call['args']['headers'][$name] ?? null;
            }
        }
        throw new RuntimeException("no request was made to $endpoint");
    }

    private static function testCustomHeadersHonouredOnTheSaveThatSetsThem(): void
    {
        // A merchant pastes key and headers together on a first save. The
        // verification call runs before the settings persist, so reading the
        // stored rows would send none, the firewall would block it, and the
        // key would be reverted as unverifiable.
        $gateway = self::gateway();
        $gateway->init_form_fields();
        $option_key = $gateway->get_option_key();
        $GLOBALS['__twoinc_test_options'][$option_key] = [];
        $GLOBALS['__twoinc_test_http_response'] = [
            'response' => ['code' => 200],
            'body' => json_encode(['id' => 'merchant-1', 'short_name' => 'shop']),
        ];
        $gateway->test_post_data = [
            $gateway->get_field_key('api_key') => 'new-key',
            $gateway->get_field_key('custom_headers') => [
                0 => ['name' => 'X-WAF-TOKEN', 'value' => 'waf-token-1', 'send_from_browser' => '1'],
                1 => ['name' => 'X-Tenant', 'value' => 'tenant-7'],
            ],
            $gateway->get_field_key('surcharge_tax_treatment') => 'standard',
        ];
        $gateway->process_admin_options();

        TinyAssert::same('waf-token-1', self::headerSentTo('/v1/merchant/verify_api_key', 'X-WAF-TOKEN'));
        TinyAssert::same('tenant-7', self::headerSentTo('/v1/merchant/verify_api_key', 'X-Tenant'));
        $saved = get_option($option_key, []);
        TinyAssert::same('new-key', $saved['api_key'] ?? null, 'the verified key must persist, not revert');
        TinyAssert::same('X-WAF-TOKEN', $saved['custom_headers'][0]['name'] ?? null);
        TinyAssert::same('waf-token-1', $saved['custom_headers'][0]['value'] ?? null);
        TinyAssert::same('yes', $saved['custom_headers'][0]['send_from_browser'] ?? null);
        TinyAssert::same('no', $saved['custom_headers'][1]['send_from_browser'] ?? null);
    }

    private static function testCustomHeaderNewlinesNeverReachTheHeader(): void
    {
        // A stored value carrying a newline is a split request, and a row can
        // predate the save-time validation.
        $gateway = self::firewallGateway(['api_key' => 'key', 'custom_headers' => [
            ['name' => 'X-WAF-TOKEN', 'value' => " waf\r\ntoken-1\n", 'send_from_browser' => 'no'],
            ['name' => 'X-Tenant', 'value' => 'tenant-7', 'send_from_browser' => 'no'],
        ]]);
        $gateway->make_request('/v1/order_intent', ['a' => 1]);

        TinyAssert::same(false, array_key_exists('X-WAF-TOKEN', self::sentHeaders()));
        TinyAssert::same('tenant-7', self::sentHeaders()['X-Tenant'] ?? null, 'the usable row still travels');
    }

    /** WP slashes the settings POST; nothing downstream may carry those slashes. */
    private static function testCustomHeadersSurviveTheSlashedPostByteIdentically(): void
    {
        $cases = [
            ["X-Tenant's-Key", "the shop's token", 'an apostrophe is a valid token character in a name'],
            ['X-Quote', 'say "hi"', 'a double quote is printable and must not be escaped'],
            ['X-Backslash', 'a\\b', 'a lone backslash must not multiply'],
            ['X-Plain', 'waf-token-1', 'a plain value is untouched'],
        ];
        foreach ($cases as [$name, $value, $description]) {
            $GLOBALS['__twoinc_test_http_calls'] = [];
            $GLOBALS['__twoinc_test_logs'] = [];
            $gateway = self::gateway();
            $gateway->init_form_fields();
            $option_key = $gateway->get_option_key();
            $GLOBALS['__twoinc_test_options'][$option_key] = ['enable_api_logging' => 'yes'];
            $GLOBALS['__twoinc_test_http_response'] = [
                'response' => ['code' => 200],
                'body' => json_encode(['id' => 'merchant-1', 'short_name' => 'shop']),
            ];
            // What PHP hands the plugin: every quote and backslash slashed.
            $gateway->test_post_data = [
                $gateway->get_field_key('api_key') => 'new-key',
                $gateway->get_field_key('custom_headers') => [
                    0 => ['name' => addslashes($name), 'value' => addslashes($value)],
                ],
                $gateway->get_field_key('surcharge_tax_treatment') => 'standard',
            ];
            $gateway->process_admin_options();

            // Storage.
            $saved = get_option($option_key, []);
            TinyAssert::same($name, $saved['custom_headers'][0]['name'] ?? null, $description);
            TinyAssert::same($value, $saved['custom_headers'][0]['value'] ?? null, $description);
            // The verification call made during that same save.
            TinyAssert::same($value, self::headerSentTo('/v1/merchant/verify_api_key', $name), $description);
            // Outbound header + debug log, read back from storage.
            $GLOBALS['__twoinc_test_http_calls'] = [];
            $GLOBALS['__twoinc_test_logs'] = [];
            $saved['enable_api_logging'] = 'yes';
            $GLOBALS['__twoinc_test_options'][$option_key] = $saved;
            $reloaded = self::gateway();
            $reloaded->init_form_fields();
            $reloaded->init_settings();
            $reloaded->make_request('/v1/order_intent', ['a' => 1]);
            TinyAssert::same($value, self::sentHeaders()[$name] ?? null, $description);
            $logs = $GLOBALS['__twoinc_test_logs'];
            TinyAssert::true($logs !== [], "api logging was enabled but nothing was logged: $description");
            $logged = end($logs)['context']['request']['headers'] ?? [];
            TinyAssert::same('[REDACTED]', $logged[$name] ?? null, "the log names the header verbatim: $description");
        }
    }

    private static function testCustomHeadersRedactedFromTheApiLog(): void
    {
        $gateway = self::firewallGateway([
            'api_key' => 'key',
            'custom_headers' => [
                ['name' => 'X-WAF-TOKEN', 'value' => 'waf-token-1', 'send_from_browser' => 'no'],
                ['name' => 'X-Tenant', 'value' => 'tenant-7', 'send_from_browser' => 'yes'],
            ],
            'enable_api_logging' => 'yes',
        ]);
        $gateway->make_request('/v1/order_intent', ['a' => 1]);

        $logs = $GLOBALS['__twoinc_test_logs'];
        TinyAssert::true($logs !== [], 'api logging was enabled but nothing was logged');
        $logged = $logs[count($logs) - 1]['context']['request']['headers'] ?? [];

        // Every configured row, not just the one that used to be hardcoded.
        TinyAssert::same('[REDACTED]', $logged['X-WAF-TOKEN'] ?? null);
        TinyAssert::same('[REDACTED]', $logged['X-Tenant'] ?? null);
        TinyAssert::same('[REDACTED]', $logged['X-API-Key'] ?? null);
        // A header the plugin composes itself stays legible in the log.
        TinyAssert::same('application/json; charset=utf-8', $logged['Content-Type'] ?? null);
        // The redaction must not reach the wire copy of the headers.
        TinyAssert::same('waf-token-1', self::sentHeaders()['X-WAF-TOKEN'] ?? null);
        TinyAssert::same('tenant-7', self::sentHeaders()['X-Tenant'] ?? null);
    }

    /**
     * The `firewall_token` fields never reached a release, so there is
     * nothing to carry into the header table — only two dead keys to drop.
     */
    private static function testLegacyFirewallTokenKeysDroppedWithNoMigration(): void
    {
        TinyAssert::same(
            false,
            method_exists(WC_Twoinc::class, 'migrate_firewall_token_to_custom_headers'),
            'the migration is gone: a seeded row would invent config no merchant ever set'
        );

        $gateway = self::gateway();
        $key = $gateway->get_option_key();
        $drop = new ReflectionMethod(WC_Twoinc::class, 'drop_removed_settings');
        $drop->setAccessible(true);

        $GLOBALS['__twoinc_test_options'][$key] = [
            'firewall_token' => 'waf-token-1',
            'firewall_token_browser' => 'yes',
            'api_key' => 'keep-me',
        ];
        $gateway->init_settings();
        $drop->invoke($gateway);

        TinyAssert::same(['api_key' => 'keep-me'], $GLOBALS['__twoinc_test_options'][$key]);
        TinyAssert::same([], $gateway->get_custom_headers(), 'no row is seeded from the dropped keys');
    }

    /**
     * Run one proxy handler against a gateway double, as the wc_ajax hook
     * would, and hand back what it sent to the browser. The gateway is
     * switched on unless a case says otherwise (TWO-27227).
     */
    private static function runProxyHandler($gateway, string $handler, string $enabled = 'yes'): array
    {
        $gateway->enabled = $enabled;
        $prop = new ReflectionProperty(WC_Twoinc::class, 'instance');
        $prop->setAccessible(true);
        $prop->setValue(null, $gateway);
        $GLOBALS['__twoinc_test_ajax_json'] = null;
        // The intent is composed from the live cart, so every handler runs with one.
        $cart = WC()->cart;
        $customer = WC()->customer;
        WC()->cart = $GLOBALS['__twoinc_test_intent_cart'] ?? new StubIntentCart();
        WC()->customer = null;
        try {
            WC_Twoinc_Api_Proxy::$handler();
        } finally {
            $prop->setValue(null, null);
            WC()->cart = $cart;
            WC()->customer = $customer;
        }
        return $GLOBALS['__twoinc_test_ajax_json'] ?? [];
    }

    /** The upstream call one proxy handler made, as make_request received it. */
    private static function proxyGateway(?array $reply = null)
    {
        return new class ($reply) extends WC_Twoinc {
            public $calls = [];
            private $reply;

            public function __construct($reply)
            {
                $this->reply = $reply ?? ['response' => ['code' => 200], 'body' => '{"items":[]}'];
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_option($key, $empty_value = null)
            {
                $seeded = [
                    'merchant_short_name' => 'shortname-from-settings',
                ];
                return $seeded[$key] ?? $empty_value ?? '';
            }

            public function get_merchant_id()
            {
                return 'merchant-from-settings';
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                $this->calls[] = ['endpoint' => $endpoint, 'payload' => $payload, 'method' => $method, 'params' => $params];
                return $this->reply;
            }
        };
    }

    private static function testApiProxyRefusesEveryCallWithoutTheCheckoutToken(): void
    {
        // The proxies spend the merchant's API key, so an unauthenticated
        // caller reaching them would be a free lookup oracle.
        $GLOBALS['__twoinc_test_ajax_referer_ok'] = false;
        $handlers = [
            'ajax_company_search',
            'ajax_company_by_id',
            'ajax_order_intent',
            'ajax_payment_terms',
            'ajax_supported_countries',
        ];
        foreach ($handlers as $handler) {
            $gateway = self::proxyGateway();
            $response = self::runProxyHandler($gateway, $handler);

            TinyAssert::same(false, $response['success'] ?? null, "$handler served a request with no valid security token");
            TinyAssert::same([], $gateway->calls, "$handler reached the API with no valid security token");
        }
    }

    private static function testApiProxyRelaysUpstreamBodyAndStatusVerbatim(): void
    {
        // The browser handlers parse the API's own response shape, so an
        // envelope around it — or a flattened status — breaks them silently.
        $gateway = self::proxyGateway(['response' => ['code' => 404], 'body' => '{"error":"not found"}']);
        $_REQUEST = ['q' => 'exampleco', 'country' => 'GB', 'limit' => '50', 'offset' => '0'];
        $response = self::runProxyHandler($gateway, 'ajax_company_search');
        $_REQUEST = [];

        TinyAssert::same(['error' => 'not found'], $response['relayed'] ?? null);
        TinyAssert::same(404, $response['status'] ?? null);
        TinyAssert::same('/companies/v2/company', $gateway->calls[0]['endpoint']);
        TinyAssert::same('GET', $gateway->calls[0]['method']);
        TinyAssert::same('exampleco', $gateway->calls[0]['params']['q']);
        TinyAssert::same('GB', $gateway->calls[0]['params']['country']);
    }

    private static function testApiProxyCompanyLookupKeepsTheIdToOnePathSegment(): void
    {
        // The id lands in the request path, so a separator in it would
        // retarget the call at another endpoint on the API host.
        $cases = [
            ['12345678', '/companies/v2/company/12345678', true, 'a plain id is looked up'],
            ['GB/12345678', null, false, 'a slash is refused, not encoded away'],
            ['', null, false, 'no id is refused'],
        ];
        foreach ($cases as [$lookupId, $endpoint, $served, $description]) {
            $gateway = self::proxyGateway();
            $_REQUEST = ['lookup_id' => $lookupId];
            $response = self::runProxyHandler($gateway, 'ajax_company_by_id');
            $_REQUEST = [];

            if ($served) {
                TinyAssert::same($endpoint, $gateway->calls[0]['endpoint'], $description);
            } else {
                TinyAssert::same(false, $response['success'] ?? null, $description);
                TinyAssert::same([], $gateway->calls, $description);
            }
        }
    }

    /** With no country there is no registry to search, so Two is never asked (TWO-27235). */
    private static function testApiProxyCompanySearchRefusesAnEmptyCountry(): void
    {
        $cases = [
            [['q' => 'exampleco', 'country' => 'GB'], true, 'a country is searched'],
            [['q' => 'exampleco', 'country' => ''], false, 'an empty country is refused'],
            [['q' => 'exampleco', 'country' => '   '], false, 'a blank country is refused'],
            [['q' => 'exampleco'], false, 'a missing country is refused'],
        ];
        foreach ($cases as [$request, $served, $description]) {
            $gateway = self::proxyGateway();
            $_REQUEST = $request;
            $response = self::runProxyHandler($gateway, 'ajax_company_search');
            $_REQUEST = [];

            if ($served) {
                TinyAssert::same('GB', $gateway->calls[0]['params']['country'] ?? null, $description);
            } else {
                TinyAssert::same(['success' => false, 'data' => 'Country required', 'status' => 400], $response, $description);
                TinyAssert::same([], $gateway->calls, $description);
            }
        }
    }

    /** A registry postcode is written as its country writes it, and never invented (TWO-27159). */
    private static function testPostcodeFormatFitsTheCountrysWrittenFormOrLeavesItAlone(): void
    {
        $cases = [
            ['1234AB', 'NL', '1234 AB', 'a Dutch postcode gains its space'],
            ['1234ab', 'nl', '1234 ab', 'letter case and a lower-case country are kept'],
            ['1234 AB', 'NL', '1234 AB', 'a postcode already in form is unchanged'],
            ['00950', 'PL', '00-950', 'a Polish postcode gains its hyphen'],
            ['11122', 'SE', '111 22', 'a Swedish postcode gains its space'],
            ['1000-001', 'PT', '1000-001', 'a Portuguese postcode keeps its hyphen'],
            ['VLT1117', 'MT', 'VLT 1117', 'a Maltese postcode with letters and digits'],
            ['1 0 1 1 5', 'DE', '10115', 'stray spaces are dropped where the format has none'],
            ['1234A', 'NL', '1234A', 'too short to fill the format is relayed unchanged'],
            ['1234ABC', 'NL', '1234ABC', 'too long for the format is relayed unchanged'],
            ['12345', 'NL', '12345', 'a digit in a letter slot is relayed unchanged'],
            ['SW1A1AA', 'GB', 'SW1A1AA', 'a country with no fixed format is relayed unchanged'],
            ['1234AB', '', '1234AB', 'no country is relayed unchanged'],
            ['', 'NL', '', 'an empty postcode stays empty'],
        ];
        foreach ($cases as [$postcode, $country, $expected, $description]) {
            TinyAssert::same($expected, WC_Twoinc_Postcode_Format::fit($postcode, $country), $description);
        }
    }

    /**
     * The address lookup's postcodes reach the browser as their country writes
     * them, judged by the address's own country, else the company's; an error
     * body is relayed untouched (TWO-27159).
     */
    private static function testApiProxyCompanyLookupRelaysPostcodesAsTheirCountryWritesThem(): void
    {
        $body = [
            'country' => 'NL',
            'addresses' => [
                ['postal_code' => '1234AB', 'phone_number' => '+31201234567'],
                ['postal_code' => '00950', 'country' => 'PL'],
                ['city' => 'Amsterdam'],
            ],
        ];
        $cases = [
            [200, $body, [
                'country' => 'NL',
                'addresses' => [
                    ['postal_code' => '1234 AB', 'phone_number' => '+31201234567'],
                    ['postal_code' => '00-950', 'country' => 'PL'],
                    ['city' => 'Amsterdam'],
                ],
            ], 'each postcode is fitted by its own country, else the company\'s'],
            [404, ['error' => 'not found'], ['error' => 'not found'], 'an error body is relayed verbatim'],
            [500, $body, $body, 'a failed lookup is not reshaped'],
        ];
        foreach ($cases as [$status, $upstream, $expected, $description]) {
            $gateway = self::proxyGateway(['response' => ['code' => $status], 'body' => json_encode($upstream)]);
            $_REQUEST = ['lookup_id' => '12345678'];
            $response = self::runProxyHandler($gateway, 'ajax_company_by_id');
            $_REQUEST = [];

            TinyAssert::same($expected, $response['relayed'] ?? null, $description);
            TinyAssert::same($status, $response['status'] ?? null, $description);
        }
    }

    /**
     * Company search and the address lookup ran unauthenticated while they were
     * browser-direct. Proxied, all four spend the merchant's key, so the API can
     * start requiring auth on every endpoint.
     */
    private static function testApiProxyEveryEndpointAuthenticatesWithTheApiKey(): void
    {
        $cases = [
            ['ajax_company_search', ['country' => 'GB', 'q' => 'ab'], [], '/companies/v2/company'],
            ['ajax_company_by_id', ['lookup_id' => '12345678'], [], '/companies/v2/company/12345678'],
            [
                'ajax_payment_terms',
                ['buyer_organization_number' => '12345678', 'country_prefix' => 'GB'],
                [],
                '/v1/payment_terms',
            ],
            ['ajax_order_intent', [], ['intent' => '{"gross_amount":"10.00"}'], '/v1/order_intent'],
            ['ajax_supported_countries', [], [], '/companies/v2/supported-countries'],
        ];
        foreach ($cases as [$handler, $request, $post, $endpoint]) {
            unset($GLOBALS['__twoinc_test_http_calls']);
            $gateway = self::firewallGateway(['api_key' => 'merchant-api-key']);
            $_REQUEST = $request;
            $_POST = $post;
            self::runProxyHandler($gateway, $handler);
            $_REQUEST = [];
            $_POST = [];

            $calls = $GLOBALS['__twoinc_test_http_calls'] ?? [];
            TinyAssert::true($calls !== [], "$handler made no upstream call at all");
            // Not necessarily the first call: a handler may resolve merchant
            // configuration before relaying.
            TinyAssert::true(
                array_filter($calls, static function ($call) use ($endpoint) {
                    return strpos($call['url'], $endpoint) !== false;
                }) !== [],
                "$handler must address $endpoint"
            );
            TinyAssert::same(
                'merchant-api-key',
                self::sentHeaders()['X-API-Key'] ?? null,
                "$endpoint must be authenticated with the merchant's API key"
            );
        }
    }

    private static function testApiProxyPaymentTermsResolvesTheMerchantServerSide(): void
    {
        // Merchant identity used to come from the page. Taking it from the
        // request would let a caller bill a lookup to another merchant.
        $gateway = self::proxyGateway();
        $_REQUEST = [
            'merchant_id' => 'someone-elses-merchant',
            'merchant_short_name' => 'someone-elses-shop',
            'buyer_organization_number' => '12345678',
            'country_prefix' => 'GB',
        ];
        self::runProxyHandler($gateway, 'ajax_payment_terms');
        $_REQUEST = [];

        $params = $gateway->calls[0]['params'];
        TinyAssert::same('merchant-from-settings', $params['merchant_id']);
        TinyAssert::same('shortname-from-settings', $params['merchant_short_name']);
        TinyAssert::same('12345678', $params['buyer_organization_number']);
        TinyAssert::same('GB', $params['country_prefix']);
    }

    private static function testApiProxySupportedCountriesRelaysTheGlobalListWithNoRequestParams(): void
    {
        // The list is global, not per-country — nothing from the
        // browser should reach the upstream call.
        $gateway = self::proxyGateway(['response' => ['code' => 200], 'body' => '{"supported_countries":["GB","US"]}']);
        $response = self::runProxyHandler($gateway, 'ajax_supported_countries');

        TinyAssert::same(['supported_countries' => ['GB', 'US']], $response['relayed'] ?? null);
        TinyAssert::same('/companies/v2/supported-countries', $gateway->calls[0]['endpoint']);
        TinyAssert::same('GET', $gateway->calls[0]['method']);
        TinyAssert::same([], $gateway->calls[0]['params']);
    }

    private static function testApiProxyOrderIntentPostsTheDecodedBodyOrRefuses(): void
    {
        $gateway = self::proxyGateway();
        $_POST = ['intent' => json_encode(['buyer' => ['company' => ['company_name' => 'ACME']]])];
        self::runProxyHandler($gateway, 'ajax_order_intent');
        $_POST = [];

        TinyAssert::same('/v1/order_intent', $gateway->calls[0]['endpoint']);
        TinyAssert::same('POST', $gateway->calls[0]['method']);
        TinyAssert::same('ACME', $gateway->calls[0]['payload']['buyer']['company']['company_name']);

        // A body that does not decode reaches the API as an empty payload
        // otherwise, which the API answers as a decline.
        $gateway = self::proxyGateway();
        $_POST = ['intent' => 'not json'];
        $response = self::runProxyHandler($gateway, 'ajax_order_intent');
        $_POST = [];

        TinyAssert::same(false, $response['success'] ?? null);
        TinyAssert::same([], $gateway->calls);
    }

    private static function testApiProxyOrderIntentResolvesTheMerchantServerSide(): void
    {
        // The relay spends the merchant's own API key and is reachable by any
        // visitor, so a browser-supplied identity would let one merchant's
        // shop raise intents against another's account.
        $gateway = self::proxyGateway();
        $_POST = ['intent' => json_encode([
            'merchant_id' => 'someone-elses-merchant',
            'merchant_short_name' => 'someone-elses-shop',
            'gross_amount' => '100.00',
            'currency' => 'GBP',
            'buyer' => ['company' => ['company_name' => 'ACME']],
            'invoice_details' => ['due_in_days' => 999],
        ])];
        self::runProxyHandler($gateway, 'ajax_order_intent');
        $_POST = [];

        $payload = $gateway->calls[0]['payload'];
        TinyAssert::same('merchant-from-settings', $payload['merchant_id']);
        TinyAssert::same('shortname-from-settings', $payload['merchant_short_name']);
        // Amounts come from the cart server-side, never from the request (TWO-26092).
        TinyAssert::same('125.00', $payload['gross_amount']);
        TinyAssert::same('ACME', $payload['buyer']['company']['company_name']);
        // Anything outside the allowlist is dropped rather than relayed.
        TinyAssert::same(false, array_key_exists('invoice_details', $payload));
    }

    /**
     * The buyer moves country without a page load, so the company
     * search control's own gate reads the merchant's allowlist in the browser.
     * Absent has to arrive as null, which restricts nothing — never as an
     * empty list, which restricts everything.
     */
    private static function testCheckoutBootstrapPublishesTheBuyerCountryAllowlist(): void
    {
        $gateway = new class () extends WC_Twoinc {
            public $responses = [];

            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_merchant_id()
            {
                return 'mid';
            }

            public function get_option($key, $empty_value = null)
            {
                return $key === 'api_key' ? 'key' : ($empty_value ?? '');
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                return array_shift($this->responses) ?: ['response' => ['code' => 200], 'body' => '{}'];
            }
        };

        $bootstrap = new ReflectionMethod(WC_Twoinc_Checkout::class, 'prepare_twoinc_object');
        $bootstrap->setAccessible(true);
        $checked = WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on');
        $attempted = WC_Twoinc_Brand::prefixed_name('merchant_record_attempted_on');

        // [merchant record, what the browser must be handed, why].
        $cases = [
            [[], null, 'no allowlist reaches the browser as null'],
            [['supported_buyer_countries' => ['NL', 'de']], ['NL', 'DE'], 'a list arrives normalised'],
            [['supported_buyer_countries' => []], [], 'an empty list arrives as one, not as absent'],
        ];

        foreach ($cases as [$record, $expected, $description]) {
            WC_Twoinc::reset_merchant_record_memo();
            unset($GLOBALS['__twoinc_test_options'][$checked], $GLOBALS['__twoinc_test_options'][$attempted]);
            $gateway->responses = [['response' => ['code' => 200], 'body' => json_encode($record)]];

            $params = $bootstrap->invoke(new WC_Twoinc_Checkout($gateway), []);

            TinyAssert::true(
                array_key_exists('supported_buyer_countries', $params),
                $description . ' (the key must be published at all)'
            );
            TinyAssert::same($expected, $params['supported_buyer_countries'], $description);
        }
    }

    private static function testApiProxyRelaysAnEmptyUpstreamBodyAsAnObject(): void
    {
        // `null` in the response would reach the browser handlers as a literal,
        // and every one of them reads a property off it.
        $gateway = self::proxyGateway(['response' => ['code' => 200], 'body' => '']);
        $_REQUEST = ['lookup_id' => '12345678'];
        $response = self::runProxyHandler($gateway, 'ajax_company_by_id');
        $_REQUEST = [];

        TinyAssert::same([], $response['relayed'] ?? null);
        TinyAssert::same(200, $response['status'] ?? null);
    }

    private static function testCheckoutBootstrapProxiesEveryCallAndPublishesNoToken(): void
    {
        $gateway = self::proxyGateway();
        $checkout = new WC_Twoinc_Checkout($gateway);
        $method = new ReflectionMethod(WC_Twoinc_Checkout::class, 'prepare_twoinc_object');
        $method->setAccessible(true);
        $params = $method->invoke($checkout, []);

        $expected = [
            'company_search_url' => 'two_company_search',
            'company_by_id_url' => 'two_company_by_id',
            'order_intent_url' => 'two_order_intent',
            'payment_terms_url' => 'two_payment_terms',
            'supported_countries_url' => 'two_supported_countries',
        ];
        foreach ($expected as $key => $action) {
            TinyAssert::same(
                'https://shop.example.test/?wc-ajax=' . $action,
                $params['api_proxy'][$key] ?? null,
                "$key must address the store's own proxy"
            );
        }
        TinyAssert::true(
            ($params['api_proxy']['csrf_token'] ?? '') !== '',
            'the proxy bootstrap must carry a security token for the handlers to check'
        );
        // The token gates the merchant's own network egress, so nothing the
        // browser can read may carry it — key or value, at any depth.
        TinyAssert::true(
            strpos(json_encode($params), 'waf-token-1') === false,
            'the checkout bootstrap must not publish the firewall token'
        );
    }


    /** The configured [max, window] for one route, read from the class itself. */
    private static function rateLimit(string $route): array
    {
        $const = new ReflectionClassConstant(WC_Twoinc_Rate_Limiter::class, 'LIMITS');
        return $const->getValue()[$route];
    }

    /** Spend a route's whole allowance, leaving the next call over the limit. */
    private static function exhaustRateLimit(string $route): void
    {
        list($max) = self::rateLimit($route);
        for ($i = 0; $i < $max; $i++) {
            TinyAssert::true(
                WC_Twoinc_Rate_Limiter::check($route),
                "$route refused request " . ($i + 1) . " of its own allowance"
            );
        }
    }

    private static function testRateLimitAllowsTheWholeAllowanceThenRefuses(): void
    {
        // Every wc-ajax route is anonymous and six of the eight spend the
        // merchant's API key upstream, so the allowance is what stands
        // between a scraper and the merchant's bill.
        $routes = [
            ['term_fees', 300, 60, 'rides every checkout update at a 1s debounce, so several concurrent checkouts behind one office address must fit'],
            ['company_search', 60, 60, 'debounced per typed word'],
            ['sole_trader_tokens', 60, 60, 'one mint per page plus refreshes, and several colleagues may sign up at once'],
            ['order_intent', 30, 60, 'several per checkout from many call sites'],
            ['company_by_id', 30, 60, 'one per company the buyer picks'],
            ['payment_terms', 30, 60, 'one per captured company'],
            ['sole_trader_availability', 30, 60, 'cached per country by the browser'],
            ['supported_countries', 20, 60, 'fetched once per page load, not per keystroke'],
        ];
        // select_term makes no upstream call, so metering it would only cost a
        // buyer their term choice for nothing.
        $const = new ReflectionClassConstant(WC_Twoinc_Rate_Limiter::class, 'LIMITS');
        TinyAssert::same(
            array_column($routes, 0),
            array_keys($const->getValue()),
            'the metered route list changed'
        );
        foreach ($routes as list($route, $max, $window, $why)) {
            TinyAssert::same([$max, $window], self::rateLimit($route), "$route limit changed ($why)");

            $GLOBALS['__twoinc_test_transients'] = [];
            for ($i = 0; $i < $max; $i++) {
                TinyAssert::true(
                    WC_Twoinc_Rate_Limiter::check($route),
                    "$route refused a request inside its own allowance ($why)"
                );
            }
            $GLOBALS['__twoinc_test_ajax_json'] = null;
            TinyAssert::same(
                false,
                WC_Twoinc_Rate_Limiter::check($route),
                "$route served request " . ($max + 1) . ", one past its allowance ($why)"
            );
            TinyAssert::same(
                429,
                $GLOBALS['__twoinc_test_ajax_json']['status'] ?? null,
                "$route must refuse with 429, not a silent drop ($why)"
            );
            TinyAssert::same(
                false,
                $GLOBALS['__twoinc_test_ajax_json']['success'] ?? null,
                "$route refusal must be an error envelope ($why)"
            );
        }
    }

    private static function testRateLimitAllowanceReturnsOnceTheWindowHasPassed(): void
    {
        // A buyer who trips the limit must be able to finish their checkout,
        // so the bucket is bound by the window it recorded, not by the
        // transient's TTL — an object cache may keep or drop that at will.
        $cases = [
            [61, true, 'a bucket older than the window starts over'],
            [59, false, 'a bucket still inside the window keeps counting'],
        ];
        foreach ($cases as list($age, $allowed, $description)) {
            $GLOBALS['__twoinc_test_transients'] = [];
            self::exhaustRateLimit('company_search');
            TinyAssert::same(false, WC_Twoinc_Rate_Limiter::check('company_search'), "setup: $description");

            // Age the recorded window rather than the TTL the stub ignores.
            foreach ($GLOBALS['__twoinc_test_transients'] as $key => $bucket) {
                $GLOBALS['__twoinc_test_transients'][$key]['start'] = time() - $age;
            }
            TinyAssert::same($allowed, WC_Twoinc_Rate_Limiter::check('company_search'), $description);
        }
    }

    private static function testRateLimitBucketsAreSeparatePerRouteAndPerClient(): void
    {
        // One buyer exhausting a route must not lock out either another route
        // or another buyer; a shared bucket would take the whole shop down
        // with one abuser.
        $GLOBALS['__twoinc_test_transients'] = [];
        $_SERVER['REMOTE_ADDR'] = '198.51.100.7';
        self::exhaustRateLimit('sole_trader_tokens');
        TinyAssert::same(false, WC_Twoinc_Rate_Limiter::check('sole_trader_tokens'), 'setup: the route is spent');

        TinyAssert::true(
            WC_Twoinc_Rate_Limiter::check('company_search'),
            'exhausting one route must not refuse another'
        );

        $_SERVER['REMOTE_ADDR'] = '198.51.100.8';
        TinyAssert::true(
            WC_Twoinc_Rate_Limiter::check('sole_trader_tokens'),
            'one client exhausting a route must not refuse a different client'
        );

        $_SERVER['REMOTE_ADDR'] = '198.51.100.7';
        TinyAssert::same(
            false,
            WC_Twoinc_Rate_Limiter::check('sole_trader_tokens'),
            'the exhausted client must still be refused after another client was served'
        );
        unset($_SERVER['REMOTE_ADDR']);
    }

    private static function testRateLimitCountsRefusedRequestsSoAnAbuserCannotSitOnTheLimit(): void
    {
        // Metering only the requests that succeed would let an abuser park on
        // the limit and be served again the instant anything expired.
        $GLOBALS['__twoinc_test_transients'] = [];
        self::exhaustRateLimit('order_intent');
        for ($i = 0; $i < 25; $i++) {
            TinyAssert::same(false, WC_Twoinc_Rate_Limiter::check('order_intent'), 'a refused request must stay refused');
        }
        $bucket = reset($GLOBALS['__twoinc_test_transients']);
        list($max) = self::rateLimit('order_intent');
        TinyAssert::same(
            $max + 25,
            $bucket['count'] ?? null,
            'refused requests must be counted, not dropped from the bucket'
        );
    }

    private static function testRateLimitNeverStoresTheClientAddressInTheKey(): void
    {
        // The key reaches the object cache and any transient inspector, so the
        // address is hashed rather than written through.
        $GLOBALS['__twoinc_test_transients'] = [];
        $_SERVER['REMOTE_ADDR'] = '198.51.100.9';
        WC_Twoinc_Rate_Limiter::check('company_search');
        $key = key($GLOBALS['__twoinc_test_transients']);
        unset($_SERVER['REMOTE_ADDR']);

        TinyAssert::true(strpos((string) $key, '198.51.100.9') === false, 'the key must not carry the raw address');
        TinyAssert::true(strpos((string) $key, 'company_search') !== false, 'the key must name the route it meters');
        TinyAssert::true(strlen((string) $key) <= 172, 'the key must fit the transient name limit');
    }

    private static function testCompanySearchSurvivesARealisticTypingSession(): void
    {
        // The panel debounces at 300ms and fires per typed word, so a buyer
        // looking up several companies is the cadence the limit must not
        // catch. Three lookups of an eight-request burst is a heavy but
        // ordinary session.
        $GLOBALS['__twoinc_test_transients'] = [];
        $requests = 0;
        for ($lookup = 0; $lookup < 3; $lookup++) {
            for ($keystroke = 0; $keystroke < 8; $keystroke++) {
                $requests++;
                TinyAssert::true(
                    WC_Twoinc_Rate_Limiter::check('company_search'),
                    "a buyer's normal typing was refused at request $requests"
                );
            }
        }
        list($max) = self::rateLimit('company_search');
        TinyAssert::true($requests < $max, 'the realistic session must sit below the limit, not at it');
    }

    private static function testRateLimitRefusesEveryWcAjaxHandlerBeforeItReachesTheApi(): void
    {
        // The point of the limit is that the refused request costs the
        // merchant nothing, so each handler must be metered ahead of its
        // upstream call, not after it.
        $handlers = [
            ['company_search', 'ajax_company_search', 'the company search proxy'],
            ['company_by_id', 'ajax_company_by_id', 'the registry address lookup'],
            ['order_intent', 'ajax_order_intent', 'the order intent check'],
            ['payment_terms', 'ajax_payment_terms', 'the payment terms lookup'],
            ['supported_countries', 'ajax_supported_countries', 'the supported search countries lookup'],
        ];
        foreach ($handlers as list($route, $handler, $description)) {
            $GLOBALS['__twoinc_test_transients'] = [];
            self::exhaustRateLimit($route);

            $gateway = self::proxyGateway();
            $_REQUEST = ['q' => 'exampleco', 'country' => 'GB', 'lookup_id' => '12345678'];
            $_POST = ['intent' => '{"gross_amount":"100"}'];
            $response = self::runProxyHandler($gateway, $handler);
            $_REQUEST = [];
            $_POST = [];

            TinyAssert::same(429, $response['status'] ?? null, "$description must answer 429 over the limit");
            TinyAssert::same([], $gateway->calls, "$description reached the API on a rate-limited request");
        }
    }

    private static function testRateLimitRefusesTheNonProxyHandlersToo(): void
    {
        // The four endpoints that predate the proxy are just as anonymous, and
        // term fees fans out one upstream POST per offered term.
        $handlers = [
            ['term_fees', ['WC_Twoinc_Payment_Terms', 'ajax_term_fees'], 'per-term fee quotes'],
            ['sole_trader_availability', ['WC_Twoinc_Sole_Trader', 'ajax_availability'], 'the availability check'],
            ['sole_trader_tokens', ['WC_Twoinc_Sole_Trader', 'ajax_tokens'], 'the token mint'],
        ];
        foreach ($handlers as list($route, $callable, $description)) {
            $GLOBALS['__twoinc_test_transients'] = [];
            self::exhaustRateLimit($route);

            $GLOBALS['__twoinc_test_ajax_json'] = null;
            $GLOBALS['__twoinc_test_http_calls'] = [];
            call_user_func($callable);

            TinyAssert::same(
                429,
                $GLOBALS['__twoinc_test_ajax_json']['status'] ?? null,
                "$description must answer 429 over the limit"
            );
            TinyAssert::same(
                [],
                $GLOBALS['__twoinc_test_http_calls'],
                "$description reached the network on a rate-limited request"
            );
        }
    }

    private static function testRateLimitIgnoresSpoofableProxyHeaders(): void
    {
        // With no proxy configured the identity is the socket peer. Believing
        // any of these headers from an ordinary visitor would let one abuser
        // mint a fresh bucket per request just by rotating it, which is an
        // unbounded allowance.
        $spoofs = [
            ['HTTP_X_REAL_IP', 'X-Real-IP'],
            ['HTTP_X_FORWARDED_FOR', 'X-Forwarded-For'],
            ['HTTP_CLIENT_IP', 'Client-IP'],
        ];
        foreach ($spoofs as list($server_key, $header)) {
            $GLOBALS['__twoinc_test_transients'] = [];
            self::setGatewaySettings([]);
            $_SERVER['REMOTE_ADDR'] = '203.0.113.4';
            self::exhaustRateLimit('order_intent');

            for ($i = 0; $i < 5; $i++) {
                $_SERVER[$server_key] = '198.51.100.' . $i;
                TinyAssert::same(
                    false,
                    WC_Twoinc_Rate_Limiter::check('order_intent'),
                    "a rotating $header header bought a fresh bucket"
                );
            }
            TinyAssert::same(
                1,
                count(self::rateLimitBucketKeys()),
                "a rotating $header header created a bucket per request"
            );
            unset($_SERVER[$server_key], $_SERVER['REMOTE_ADDR']);
        }
    }

    private static function testRateLimitBucketsIpv6CallersByTheirPrefix(): void
    {
        // Given a caller free to rotate inside its own /64 - which every VPS
        // and mobile subscriber is - when it does, then the allowance must not
        // follow it, while separate /64s stay metered apart.
        $cases = [
            [
                ['2001:db8:1:2::1', '2001:db8:1:2::dead:beef', '2001:db8:1:2:ffff:ffff:ffff:ffff'],
                1,
                'addresses inside one /64 must share a bucket',
            ],
            [
                ['2001:db8:1:2::1', '2001:db8:1:3::1', '2001:db8:9:9::1'],
                3,
                'addresses in different /64s must be metered apart',
            ],
            [
                ['203.0.113.1', '203.0.113.2'],
                2,
                'IPv4 addresses must stay metered individually',
            ],
        ];
        foreach ($cases as list($peers, $expected_buckets, $description)) {
            $GLOBALS['__twoinc_test_transients'] = [];
            self::setGatewaySettings([]);

            foreach ($peers as $peer) {
                $_SERVER['REMOTE_ADDR'] = $peer;
                TinyAssert::true(WC_Twoinc_Rate_Limiter::check('company_search'), "setup: $description");
            }
            unset($_SERVER['REMOTE_ADDR']);

            TinyAssert::same($expected_buckets, count(self::rateLimitBucketKeys()), $description);
        }
    }

    /** Store the gateway settings row the limiter reads its Diagnostics options from. */
    private static function setGatewaySettings(array $settings): void
    {
        $GLOBALS['__twoinc_test_options']['woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings'] = $settings;
    }

    /** The rate-limit bucket keys written so far, excluding the limiter's own bookkeeping transients. */
    private static function rateLimitBucketKeys(): array
    {
        $housekeeping = [
            WC_Twoinc_Brand::prefixed_name('rl_refusals'),
            WC_Twoinc_Brand::prefixed_name('rl_off_logged'),
        ];
        return array_values(array_filter(
            array_keys($GLOBALS['__twoinc_test_transients']),
            static function ($key) use ($housekeeping) {
                return !in_array($key, $housekeeping, true);
            }
        ));
    }

    private static function testRateLimitBelievesForwardedAddressOnlyBehindAConfiguredProxy(): void
    {
        // Keying on the socket peer collapses every buyer behind a reverse
        // proxy or CDN into one store-wide bucket, which takes checkout down.
        // A forwarded address is believed only when the peer we are actually
        // talking to is one the merchant listed, so an ordinary visitor still
        // cannot mint a bucket per request by rotating a header.
        $cases = [
            ['', '10.0.0.1', 1, 'with no trusted proxy configured the forwarded address must be ignored'],
            ['10.0.0.1', '10.0.0.1', 3, 'a bare trusted proxy address must meter the forwarded buyer'],
            ["10.0.0.0/8\n192.0.2.0/24", '10.0.0.1', 3, 'a trusted CIDR block must meter the forwarded buyer'],
            ['10.0.0.0/8', '203.0.113.9', 1, 'a peer outside the trusted list must not be able to forge an identity'],
            ['2001:db8::/32', '2001:db8::5', 3, 'an IPv6 trusted block must meter the forwarded buyer'],
            ['2001:db8::/32', '2001:dba::5', 1, 'an IPv6 peer outside the trusted block must not be believed'],
        ];
        foreach ($cases as list($trusted, $peer, $expected_buckets, $description)) {
            $GLOBALS['__twoinc_test_transients'] = [];
            self::setGatewaySettings(['trusted_proxies' => $trusted]);
            $_SERVER['REMOTE_ADDR'] = $peer;

            foreach (['198.51.100.1', '198.51.100.2', '198.51.100.3'] as $buyer) {
                $_SERVER['HTTP_X_FORWARDED_FOR'] = $buyer;
                TinyAssert::true(WC_Twoinc_Rate_Limiter::check('company_search'), "setup: $description");
            }
            unset($_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['REMOTE_ADDR']);

            TinyAssert::same($expected_buckets, count(self::rateLimitBucketKeys()), $description);
        }
    }

    private static function testRateLimitTakesTheRightmostNonTrustedForwardedHop(): void
    {
        // Everything left of the last trusted hop was written by a proxy we do
        // not trust, so the buyer could have chosen it.
        $cases = [
            ['1.2.3.4, 9.9.9.9, 10.0.0.2', '9.9.9.9', 'the rightmost hop outside the trusted list is the identity'],
            ['9.9.9.9', '9.9.9.9', 'a single forwarded hop is the identity'],
            ['9.9.9.9:41234', '9.9.9.9', 'a port on the forwarded hop must be stripped'],
            ['::ffff:9.9.9.9', '9.9.9.9', 'an IPv4-mapped hop must meter as that IPv4 address'],
            ['[2001:dba::7]:41234', '2001:dba::7', 'a bracketed IPv6 hop with a port must be unwrapped'],
        ];
        foreach ($cases as list($forwarded, $expected_identity, $description)) {
            // The key the limiter writes for the claimed identity, established
            // by connecting as that address with no proxy in play.
            $GLOBALS['__twoinc_test_transients'] = [];
            self::setGatewaySettings([]);
            $_SERVER['REMOTE_ADDR'] = $expected_identity;
            WC_Twoinc_Rate_Limiter::check('company_search');
            $expected_key = self::rateLimitBucketKeys()[0] ?? null;

            $GLOBALS['__twoinc_test_transients'] = [];
            self::setGatewaySettings(['trusted_proxies' => "10.0.0.0/8\n2001:db8::/32"]);
            $_SERVER['REMOTE_ADDR'] = '10.0.0.1';
            $_SERVER['HTTP_X_FORWARDED_FOR'] = $forwarded;
            WC_Twoinc_Rate_Limiter::check('company_search');
            unset($_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['REMOTE_ADDR']);

            TinyAssert::same($expected_key, self::rateLimitBucketKeys()[0] ?? null, $description);
        }
    }

    private static function testRateLimitReadsXRealIpWhenForwardedForNamesNobody(): void
    {
        // nginx and HAProxy commonly set only X-Real-IP. A merchant who has
        // correctly listed their proxy would otherwise still see every buyer
        // collapse into the proxy's own bucket, with a refusal log telling them
        // to do the thing they have already done.
        $cases = [
            ['198.51.100.7', '', '198.51.100.7', 'a proxy that sets only X-Real-IP must meter the buyer behind it'],
            ['', '198.51.100.7', '198.51.100.7', 'a proxy that sets only X-Forwarded-For must keep working'],
            ['198.51.100.8', '198.51.100.7', '198.51.100.7', 'X-Forwarded-For carries the chain, so it wins over X-Real-IP'],
            ['::ffff:198.51.100.7', '', '198.51.100.7', 'an IPv4-mapped X-Real-IP must meter as that IPv4 address'],
            ['198.51.100.7:41234', '', '198.51.100.7', 'a port on X-Real-IP must be stripped'],
            // Everything the proxy names is still only believed because the
            // peer is trusted; a trusted value names nobody new.
            ['10.0.0.9', '', '10.0.0.1', 'an X-Real-IP that is itself a trusted proxy must fall back to the peer'],
        ];
        foreach ($cases as list($real_ip, $forwarded, $expected_identity, $description)) {
            // The key the limiter writes for the expected identity, established
            // by connecting as that address with no proxy in play.
            $GLOBALS['__twoinc_test_transients'] = [];
            self::setGatewaySettings([]);
            $_SERVER['REMOTE_ADDR'] = $expected_identity;
            WC_Twoinc_Rate_Limiter::check('company_search');
            $expected_key = self::rateLimitBucketKeys()[0] ?? null;

            $GLOBALS['__twoinc_test_transients'] = [];
            self::setGatewaySettings(['trusted_proxies' => '10.0.0.0/8']);
            $_SERVER['REMOTE_ADDR'] = '10.0.0.1';
            if ($real_ip !== '') {
                $_SERVER['HTTP_X_REAL_IP'] = $real_ip;
            }
            if ($forwarded !== '') {
                $_SERVER['HTTP_X_FORWARDED_FOR'] = $forwarded;
            }
            WC_Twoinc_Rate_Limiter::check('company_search');
            unset($_SERVER['HTTP_X_REAL_IP'], $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['REMOTE_ADDR']);

            TinyAssert::same($expected_key, self::rateLimitBucketKeys()[0] ?? null, $description);
        }
    }

    private static function testRateLimitUpgradeNoticeIsRaisedOnceAndNeverAgain(): void
    {
        // Metering degrades checkout quietly behind a CDN, so the merchant is
        // pointed at Diagnostics once - and, having answered it, never again on
        // any later upgrade.
        $option = WC_Twoinc_Brand::prefixed_name('rate_limit_notice');
        unset($GLOBALS['__twoinc_test_options'][$option]);
        $GLOBALS['__twoinc_test_caps'] = ['manage_woocommerce'];

        WC_Twoinc_Rate_Limiter::maybe_raise_upgrade_notice();
        TinyAssert::same('pending', get_option($option, ''), 'the first admin request after an upgrade must raise the notice');
        TinyAssert::true(self::renderedUpgradeNotice() !== '', 'a raised notice must render');

        WC_Twoinc_Rate_Limiter::dismiss_upgrade_notice();
        TinyAssert::same('', self::renderedUpgradeNotice(), 'a dismissed notice must stop rendering');

        // The upgrade routine running again is what a later plugin update, and
        // every admin page load in between, looks like.
        for ($n = 0; $n < 3; $n++) {
            WC_Twoinc_Rate_Limiter::maybe_raise_upgrade_notice();
        }
        TinyAssert::same('dismissed', get_option($option, ''), 'a later upgrade must not re-raise a dismissed notice');
        TinyAssert::same('', self::renderedUpgradeNotice(), 'a later upgrade must not bring the notice back');

        // A shop manager without the capability is not the audience, and a
        // reader must never silently consume the pending flag.
        unset($GLOBALS['__twoinc_test_options'][$option]);
        WC_Twoinc_Rate_Limiter::maybe_raise_upgrade_notice();
        $GLOBALS['__twoinc_test_caps'] = [];
        TinyAssert::same('', self::renderedUpgradeNotice(), 'a user who cannot manage WooCommerce must not see the notice');
        $GLOBALS['__twoinc_test_caps'] = ['manage_woocommerce'];
        TinyAssert::true(self::renderedUpgradeNotice() !== '', 'the notice must survive being skipped for an unprivileged user');

        // Both links dismiss it, and both carry a token scoped to the action.
        foreach (['settings', 'hide'] as $action) {
            unset($GLOBALS['__twoinc_test_options'][$option]);
            $GLOBALS['__twoinc_test_referer_actions'] = [];
            WC_Twoinc_Rate_Limiter::maybe_raise_upgrade_notice();
            $_GET['twoinc_rate_limit_notice'] = $action;
            $redirect = '';
            try {
                WC_Twoinc_Rate_Limiter::handle_upgrade_notice_click();
            } catch (RuntimeException $e) {
                $redirect = $e->getMessage();
            }
            unset($_GET['twoinc_rate_limit_notice']);

            TinyAssert::same('dismissed', get_option($option, ''), "the $action link must retire the notice");
            TinyAssert::true(strpos($redirect, 'redirect:') === 0, "the $action link must bounce so a reload cannot replay it");
            TinyAssert::same(
                ['twoinc_rate_limit_notice_' . $action],
                $GLOBALS['__twoinc_test_referer_actions'],
                "the $action link's token must be scoped to that action"
            );
        }
        $GLOBALS['__twoinc_test_caps'] = [];
    }

    /** The notice's admin_notices output, or '' when it renders nothing. */
    private static function renderedUpgradeNotice(): string
    {
        ob_start();
        WC_Twoinc_Rate_Limiter::render_upgrade_notice();
        return (string) ob_get_clean();
    }

    private static function testRateLimitTreatsAMalformedTrustedProxyEntryAsNoEntry(): void
    {
        // A prefix length that is unparseable, out of range, or zero must not
        // fall through to a permissive default. Any of them matching would make
        // every caller of that family a trusted proxy, free to name themselves
        // via X-Forwarded-For - a fresh bucket per request.
        $cases = [
            ['10.0.0.0/', '10.0.0.1', 'an empty prefix length must not match'],
            ['10.0.0.0/abc', '10.0.0.1', 'a non-numeric prefix length must not match'],
            ['10.0.0.0/8x', '10.0.0.1', 'a trailing-garbage prefix length must not match'],
            ['10.0.0.0/33', '10.0.0.1', 'an out-of-range IPv4 prefix length must not match'],
            ['2001:db8::/', '2001:db8::5', 'an empty IPv6 prefix length must not match'],
            ['2001:db8::/129', '2001:db8::5', 'an out-of-range IPv6 prefix length must not match'],
            // The cross-family bypass: a typo'd IPv6 entry read as ::/0 makes
            // every IPv6 caller trusted, and their IPv4 X-Forwarded-For is then
            // believed as their identity - a bucket per request.
            ["10.0.0.0/8\n2001:db8::/x", '2001:dba::9', 'a typo in one family must not trust every address of that family'],
            // The stray space splits into two entries, both unusable.
            ['10.0.0.0/ 8', '10.0.0.1', 'a space before the prefix length must not match'],
            // A genuine zero bit-width is the same "trust everyone" as a typo,
            // whichever way it is spelled.
            ['10.0.0.0/0', '10.0.0.1', 'a zero prefix length must not match'],
            ['10.0.0.0/00', '10.0.0.1', 'a zero prefix length written with leading zeros must not match'],
            ['0.0.0.0/0', '10.0.0.1', 'the IPv4 match-everything block must not match'],
            ['::/0', '2001:db8::5', 'the IPv6 match-everything block must not match'],
            ['2001:db8::/0', '2001:dba::9', 'a zero IPv6 prefix length must not match'],
        ];
        foreach ($cases as list($trusted, $peer, $description)) {
            $GLOBALS['__twoinc_test_transients'] = [];
            self::setGatewaySettings(['trusted_proxies' => $trusted]);
            $_SERVER['REMOTE_ADDR'] = $peer;

            foreach (['198.51.100.1', '198.51.100.2', '198.51.100.3'] as $buyer) {
                $_SERVER['HTTP_X_FORWARDED_FOR'] = $buyer;
                WC_Twoinc_Rate_Limiter::check('company_search');
            }
            unset($_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['REMOTE_ADDR']);

            TinyAssert::same(1, count(self::rateLimitBucketKeys()), $description);
        }
    }

    private static function testTrustedProxiesFieldRejectsUnusableEntriesAtSaveTime(): void
    {
        // A skipped entry is a proxy the merchant believes is trusted and is
        // not, so it has to surface on save rather than only as a strange
        // refusal log weeks later.
        $cases = [
            ["10.0.0.0/8\n2001:db8::/32\n192.0.2.7", [], 'valid addresses and CIDR blocks must save without complaint'],
            ['', [], 'an empty field must save without complaint'],
            ['10.0.0.0/', ['10.0.0.0/'], 'an empty prefix length must be reported'],
            ['10.0.0.0/abc', ['10.0.0.0/abc'], 'a non-numeric prefix length must be reported'],
            ['10.0.0.0/33', ['10.0.0.0/33'], 'an out-of-range prefix length must be reported'],
            ['not-an-address', ['not-an-address'], 'a non-address must be reported'],
            ["10.0.0.0/8\nnope/4\n2001:db8::/999", ['nope/4', '2001:db8::/999'], 'every unusable entry must be reported, not just the first'],
            ['10.0.0.0/ 8', ['10.0.0.0/', '8'], 'a space before the prefix length must be reported as the two entries it becomes'],
            // The dangerous input the merchant must not be left silent about.
            ['10.0.0.0/0', ['10.0.0.0/0'], 'a zero prefix length must be reported'],
            ['10.0.0.0/00', ['10.0.0.0/00'], 'a zero prefix length written with leading zeros must be reported'],
            ['0.0.0.0/0', ['0.0.0.0/0'], 'the IPv4 match-everything block must be reported'],
            ['::/0', ['::/0'], 'the IPv6 match-everything block must be reported'],
            // Leading zeros on a real width are just decimal, and stay usable.
            ['10.0.0.0/008', [], 'leading zeros on a legitimate prefix length must save without complaint'],
        ];
        $gateway = self::proxyGateway();
        foreach ($cases as list($value, $expected_reported, $description)) {
            $GLOBALS['__twoinc_test_admin_errors'] = [];
            $saved = $gateway->validate_trusted_proxies_field('trusted_proxies', $value);

            TinyAssert::same($value, $saved, "$description while keeping what the merchant typed");
            $errors = $GLOBALS['__twoinc_test_admin_errors'];
            TinyAssert::same($expected_reported ? 1 : 0, count($errors), $description);
            foreach ($expected_reported as $entry) {
                TinyAssert::true(
                    strpos($errors[0] ?? '', $entry) !== false,
                    "$description - '$entry' missing from: " . ($errors[0] ?? '')
                );
            }
        }
    }

    private static function testRateLimitNormalisesTheSocketPeer(): void
    {
        // A dual-stack listener reports an IPv4 peer as ::ffff:10.0.0.2, which
        // no IPv4 trusted-list entry matches - the merchant's configured proxy
        // silently stops being believed and every buyer collapses into one
        // bucket.
        $GLOBALS['__twoinc_test_transients'] = [];
        self::setGatewaySettings(['trusted_proxies' => '10.0.0.0/8']);
        $_SERVER['REMOTE_ADDR'] = '::ffff:10.0.0.2';

        foreach (['198.51.100.1', '198.51.100.2', '198.51.100.3'] as $buyer) {
            $_SERVER['HTTP_X_FORWARDED_FOR'] = $buyer;
            WC_Twoinc_Rate_Limiter::check('company_search');
        }
        unset($_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['REMOTE_ADDR']);

        TinyAssert::same(3, count(self::rateLimitBucketKeys()), 'an IPv4-mapped peer must match an IPv4 trusted-list entry');
    }

    private static function testRateLimitCanBeTurnedOffFromDiagnostics(): void
    {
        // The escape hatch for a merchant whose topology meters every buyer as
        // one address: off must be genuinely off, not a wider allowance, and
        // the default must stay on.
        $cases = [
            [['disable_rate_limiting' => 'yes'], true, 'the Diagnostics toggle set to yes must stop metering entirely'],
            [['disable_rate_limiting' => 'no'], false, 'the Diagnostics toggle set to no must keep metering'],
            [[], false, 'an unsaved setting must default to metering on'],
        ];
        list($max) = self::rateLimit('company_search');
        foreach ($cases as list($settings, $allowed, $description)) {
            $GLOBALS['__twoinc_test_transients'] = [];
            $GLOBALS['__twoinc_test_logs'] = [];
            self::setGatewaySettings($settings);
            $_SERVER['REMOTE_ADDR'] = '198.51.100.20';

            $served = true;
            for ($i = 0; $i < $max + 5; $i++) {
                $served = WC_Twoinc_Rate_Limiter::check('company_search') && $served;
            }
            unset($_SERVER['REMOTE_ADDR']);

            TinyAssert::same($allowed, $served, $description);
            if (!$allowed) {
                continue;
            }
            TinyAssert::same([], self::rateLimitBucketKeys(), "$description without writing a bucket");

            // Given/When/Then: metering off; requests served; the log says so
            // once, not once per request.
            $off_logs = array_values(array_filter(
                $GLOBALS['__twoinc_test_logs'],
                static function ($entry) {
                    return strpos($entry['message'] ?? '', 'Rate limiting is switched off') !== false;
                }
            ));
            TinyAssert::same(1, count($off_logs), 'turning metering off must be logged exactly once, not silently and not per request');
        }
    }

    private static function testRateLimitRefusalLogSaysWhetherOneAddressDominates(): void
    {
        // An admin reading the log has to tell one abusive caller apart from a
        // shop whose buyers all arrive on one proxy address — the second is
        // fixed by configuring the proxy, not by blocking anyone.
        // A trip by one address is only a shape once there are enough of them:
        // below the minimum sample every reading is 100% one address, which is
        // just "somebody was first".
        $GLOBALS['__twoinc_test_transients'] = [];
        $GLOBALS['__twoinc_test_logs'] = [];
        $_SERVER['REMOTE_ADDR'] = '198.51.100.30';
        self::tripRateLimit('order_intent');
        $first = end($GLOBALS['__twoinc_test_logs'])['message'] ?? '';
        TinyAssert::true(strpos($first, '1 rate-limit trip in') !== false, "a lone trip must not be reported as '1 trips': $first");
        TinyAssert::true(strpos($first, 'One address accounts for all of it') === false, "a lone trip must claim no shape: $first");
        TinyAssert::true(strpos($first, 'Spread across several addresses') === false, "a lone trip must claim no shape: $first");

        $GLOBALS['__twoinc_test_logs'] = [];
        for ($n = 0; $n < 6; $n++) {
            self::ageRateLimitWindows(120);
            self::tripRateLimit('order_intent');
        }
        $single = end($GLOBALS['__twoinc_test_logs'])['message'] ?? '';
        TinyAssert::true(strpos($single, 'from 1 client address') !== false, "one caller must be reported as one address: $single");
        TinyAssert::true(strpos($single, 'the busiest is 100%') !== false, "one caller must be reported as all of the trips: $single");
        TinyAssert::true(strpos($single, 'One address accounts for all of it') !== false, "the single-address case must name the proxy explanation: $single");
        TinyAssert::true(strpos($single, 'Trusted proxy addresses') !== false, "the single-address case must point at the setting that fixes it: $single");

        $GLOBALS['__twoinc_test_transients'] = [];
        $GLOBALS['__twoinc_test_logs'] = [];
        foreach (range(1, 5) as $n) {
            $_SERVER['REMOTE_ADDR'] = '198.51.100.4' . $n;
            self::tripRateLimit('order_intent');
        }
        unset($_SERVER['REMOTE_ADDR']);
        $many = end($GLOBALS['__twoinc_test_logs'])['message'] ?? '';
        TinyAssert::true(strpos($many, 'from 5 distinct client addresses') !== false, "many callers must be counted: $many");
        TinyAssert::true(strpos($many, 'Spread across several addresses') !== false, "many callers must not be reported as one address: $many");
        TinyAssert::true(strpos($many, 'One address accounts for all of it') === false, "many callers must not carry the single-address wording: $many");
    }

    private static function testRateLimitRefusalLogNamesADominantAddressEvenWithIncidentalCompany(): void
    {
        // The reading has to follow the share, not the count of addresses: one
        // legitimate buyer tripping once beside an abuser at 90% must not flip
        // the log to "real traffic", which is the opposite of the truth.
        $GLOBALS['__twoinc_test_transients'] = [];
        $GLOBALS['__twoinc_test_logs'] = [];

        $_SERVER['REMOTE_ADDR'] = '198.51.100.60';
        for ($n = 0; $n < 9; $n++) {
            self::ageRateLimitWindows(120);
            self::tripRateLimit('order_intent');
        }
        $_SERVER['REMOTE_ADDR'] = '198.51.100.61';
        self::ageRateLimitWindows(120);
        self::tripRateLimit('order_intent');
        unset($_SERVER['REMOTE_ADDR']);

        $mixed = end($GLOBALS['__twoinc_test_logs'])['message'] ?? '';
        TinyAssert::true(strpos($mixed, 'from 2 distinct client addresses') !== false, "both addresses must be counted: $mixed");
        TinyAssert::true(strpos($mixed, 'the busiest is 90%') !== false, "the dominant share must be reported: $mixed");
        TinyAssert::true(strpos($mixed, 'One address accounts for most of it') !== false, "a dominant address must be read as one caller: $mixed");
        TinyAssert::true(strpos($mixed, 'Trusted proxy addresses') !== false, "the dominant case must point at the setting that fixes it: $mixed");
        TinyAssert::true(strpos($mixed, 'Spread across several addresses') === false, "a dominant address must not be read as spread: $mixed");
    }

    private static function testRateLimitRefusalLedgerStopsCountingPastItsClientCap(): void
    {
        // Past the cap the shape of the traffic is already decided, so the
        // ledger must stop growing while still saying it has stopped.
        $cap = self::rateLimiterConstant('LEDGER_MAX_CLIENTS');
        $GLOBALS['__twoinc_test_transients'] = [];
        $GLOBALS['__twoinc_test_logs'] = [];

        for ($n = 0; $n < $cap; $n++) {
            $_SERVER['REMOTE_ADDR'] = '198.51.' . intdiv($n, 250) . '.' . ($n % 250 + 1);
            self::tripRateLimit('order_intent');
        }
        $at_cap = end($GLOBALS['__twoinc_test_logs'])['message'] ?? '';
        TinyAssert::true(
            strpos($at_cap, "from {$cap}+ distinct client addresses") !== false,
            "a full ledger must mark the count as a floor, not an exact total: $at_cap"
        );

        $_SERVER['REMOTE_ADDR'] = '203.0.113.99';
        self::tripRateLimit('order_intent');
        unset($_SERVER['REMOTE_ADDR']);
        $past_cap = end($GLOBALS['__twoinc_test_logs'])['message'] ?? '';
        TinyAssert::true(
            strpos($past_cap, "from {$cap}+ distinct client addresses") !== false,
            "the ledger must not grow past the cap: $past_cap"
        );
        // "this caller: 0" would read as a bug. The honest report is that the
        // ledger never saw it, and that the split therefore cannot speak for it
        // - a new abusive address arriving past the cap is exactly the case
        // where a frozen split under-reports one caller.
        TinyAssert::true(
            strpos($past_cap, 'this caller is not among them') !== false,
            "a caller the full ledger declined to record must say so, not report zero trips: $past_cap"
        );
        TinyAssert::true(
            strpos($past_cap, 'this caller: 0') === false,
            "a caller the full ledger declined to record must not report a count of its own: $past_cap"
        );
        TinyAssert::true(
            strpos($past_cap, "arrived after the ledger filled at {$cap} addresses") !== false,
            "an uncounted caller must be told the split above excludes it: $past_cap"
        );
        TinyAssert::true(
            strpos($past_cap, 'Spread across several addresses') === false,
            "the split must claim no shape for a caller it never counted: $past_cap"
        );
    }

    private static function rateLimiterConstant(string $name): int
    {
        return (int) (new ReflectionClass('WC_Twoinc_Rate_Limiter'))->getConstant($name);
    }

    /** Spend the route's allowance and take one refusal, i.e. one ledger trip. */
    private static function tripRateLimit(string $route): void
    {
        list($max) = self::rateLimit($route);
        for ($i = 0; $i < $max + 3; $i++) {
            WC_Twoinc_Rate_Limiter::check($route);
        }
    }

    /** Age every route bucket past its window, leaving the refusal ledger's own window intact. */
    private static function ageRateLimitWindows(int $seconds): void
    {
        foreach (self::rateLimitBucketKeys() as $key) {
            $GLOBALS['__twoinc_test_transients'][$key]['start'] -= $seconds;
        }
    }

    private static function testRateLimitLogsOncePerWindowNotPerRefusedRequest(): void
    {
        // A caller parked on the limit would otherwise cost a log line and two
        // option writes per refusal, which is more than serving them.
        $GLOBALS['__twoinc_test_transients'] = [];
        $GLOBALS['__twoinc_test_logs'] = [];
        $_SERVER['REMOTE_ADDR'] = '198.51.100.31';

        list($max) = self::rateLimit('order_intent');
        for ($i = 0; $i < $max + 200; $i++) {
            WC_Twoinc_Rate_Limiter::check('order_intent');
        }
        TinyAssert::same(1, count($GLOBALS['__twoinc_test_logs']), '200 refusals in one window must log once, not 200 times');

        $ledger = $GLOBALS['__twoinc_test_transients'][WC_Twoinc_Brand::prefixed_name('rl_refusals')] ?? [];
        TinyAssert::same(1, array_sum($ledger['clients'] ?? []), '200 refusals in one window must be one ledger trip');

        // Given/When/Then: the window rolls; the caller is still over; the log
        // speaks again rather than going quiet for good.
        self::ageRateLimitWindows(120);
        self::tripRateLimit('order_intent');
        unset($_SERVER['REMOTE_ADDR']);
        TinyAssert::same(2, count($GLOBALS['__twoinc_test_logs']), 'a fresh window must log again');
    }

    private static function testRateLimitLeavesTheBucketEmptyWhenTheTokenFails(): void
    {
        // The token check runs first, so noise that never proves it came from a
        // checkout page cannot fill the bucket a real buyer on the same address
        // is metered by.
        $GLOBALS['__twoinc_test_transients'] = [];
        $GLOBALS['__twoinc_test_ajax_referer_ok'] = false;
        $GLOBALS['__twoinc_test_ajax_json'] = null;

        self::runProxyHandler(self::proxyGateway(), 'ajax_order_intent');
        WC_Twoinc_Sole_Trader::ajax_tokens();

        unset($GLOBALS['__twoinc_test_ajax_referer_ok']);
        TinyAssert::same([], $GLOBALS['__twoinc_test_transients'], 'a token-failed request filled a rate-limit bucket');
    }

    private static function poTranslation(string $po, string $msgid): string
    {
        // Split into entries on blank lines and read each one's fields, rather
        // than pattern-matching a msgid/msgstr pair out of the whole file.
        //
        // The regex approach cannot be made safe: every attempt to require that
        // the line above the msgid is not a `msgctxt` was defeated by the
        // newline-matching alternative sliding forward one line. A `msgctxt` entry
        // sharing this msgid MUST NOT be matched — gettext treats it as a
        // different message and __() with no context resolves the context-less
        // entry, so the bad case is the context-less one sitting at `msgstr ""`
        // while the contextual one carries the translation: a shop rendering
        // English with this test saying translated.
        //
        // Deliberately minimal beyond that: single-line `msgid`/`msgstr` only,
        // which is the shape every entry this is used for has. A multi-line or
        // plural entry yields '' and fails the caller's assertion loudly rather
        // than being silently mis-read — a wrong-but-plausible answer is the one
        // outcome a catalogue check must not produce.
        //
        // `\R` throughout so a CRLF catalogue (a Windows checkout, core.autocrlf)
        // parses identically; a mystery '' there would be a real time sink.
        foreach (preg_split('/(?:\R)(?:[[:blank:]]*\R)+/', $po) as $entry) {
            $fields = [];
            $fuzzy = false;
            foreach (preg_split('/\R/', $entry) as $line) {
                // A fuzzy entry is NOT a translation. msgfmt excludes it from the
                // .mo by default, so the shop renders English while a naive read
                // of the .po says translated — the identical failure shape as the
                // msgctxt case above. And check-catalogues.sh cannot catch it:
                // msgfmt drops fuzzy entries from BOTH sides of its diff, so that
                // gate stays green. Latent today (no fuzzy entries in languages/),
                // which is exactly when to close it.
                if (preg_match('/^#,[[:blank:]]*(.*)$/', $line, $flags) === 1) {
                    $fuzzy = $fuzzy || in_array('fuzzy', preg_split('/[[:blank:]]*,[[:blank:]]*/', $flags[1]), true);
                }
                if (preg_match('/^(msgctxt|msgid|msgstr) "(.*)"[[:blank:]]*$/', $line, $m) === 1) {
                    // First occurrence wins, so a continuation line cannot
                    // overwrite the field it continues.
                    $fields[$m[1]] = $fields[$m[1]] ?? $m[2];
                }
            }
            if (
                $fuzzy
                || isset($fields['msgctxt'])
                || ($fields['msgid'] ?? null) !== addcslashes($msgid, '"\\')
            ) {
                continue;
            }

            return stripcslashes($fields['msgstr'] ?? '');
        }

        return '';
    }
}

/**
 * WC_Twoinc_Helper::escape_anchor_only_html is the whole trust boundary between
 * brand/merchant subtitle copy and the buyer's page, which emits it unescaped.
 */
final class AnchorOnlyHtmlSpec
{
    public static function runAll(): void
    {
        $tests = [
            'testAnchorOnlyEscaperAllowsOnlyTheLinkThisPluginEmits',
            'testEscapingIsIdempotent',
            'testAnEmptyAttributeValueRaisesNoWarning',
            'testRendersUnchangedIgnoresEntityEncodingOnly',
        ];
        foreach ($tests as $test) {
            self::$test();
            print("PASS AnchorOnlyHtmlSpec::$test\n");
        }
    }

    /**
     * The subtitle is emitted unescaped, so this escaper is the whole trust
     * boundary between brand/merchant copy and the buyer's page.
     */
    private static function testAnchorOnlyEscaperAllowsOnlyTheLinkThisPluginEmits(): void
    {
        foreach (self::cases() as list($input, $expected, $description)) {
            TinyAssert::same($expected, WC_Twoinc_Helper::escape_anchor_only_html($input), $description);
        }
    }

    /** @return array<int, array{0:string,1:string,2:string}> [input, escaped output, why] */
    private static function cases(): array
    {
        $url = 'https://faq.example.test/x';

        return [
            ['For all companies, read more.', 'For all companies, read more.', 'copy with no markup is untouched'],
            [
                'For all companies, <a href="' . $url . '" target="_blank" rel="noopener">read more</a>.',
                'For all companies, <a href="' . $url . '" target="_blank" rel="noopener">read more</a>.',
                'the anchor this plugin emits survives verbatim',
            ],
            ['<a href="' . $url . '" onclick="steal()">read more</a>', '<a href="' . $url . '">read more</a>', 'an event handler never reaches the page'],
            ['<a href="' . $url . '" style="position:fixed;inset:0">read more</a>', '<a href="' . $url . '">read more</a>', 'styling cannot turn the link into an overlay'],
            ['<a href="' . $url . '" class="btn">read more</a>', '<a href="' . $url . '">read more</a>', "copy cannot borrow the theme's classes"],
            ['<a href="' . $url . '" download="invoice.pdf">read more</a>', '<a href="' . $url . '">read more</a>', 'the link cannot be turned into a download'],
            ['<a href="' . $url . '" target="_top">read more</a>', '<a href="' . $url . '">read more</a>', 'only the _blank this plugin emits is kept'],
            ['<a href="' . $url . '" rel="me">read more</a>', '<a href="' . $url . '">read more</a>', 'only the noopener this plugin emits is kept'],
            ['<a href="javascript:alert(1)">read more</a>', 'read more', 'a script URL loses the anchor and keeps the text'],
            ['<a href="javascript:x=\'https://ok.example\'">read more</a>', 'read more', 'a script URL carrying https: later in the string is still not an http(s) target'],
            ['<a href="data:text/html,pwned">read more</a>', 'read more', 'a data URL loses the anchor and keeps the text'],
            ['<b>Bold</b> and <span style="x">span</span>', 'Bold and span', 'every non-anchor tag is dropped and its text kept'],
            ['<a href="' . $url . '">read more', '<a href="' . $url . '">read more</a>', 'an anchor left open is closed rather than swallowing the page'],
            ['read <a href="' . $url . '"', 'read &lt;a href=&quot;' . $url . '&quot;', 'a tag with no closing bracket is text, not markup'],
            ['<script>alert(1)</script>', 'alert(1)', 'a script element is reduced to inert text'],
            [
                '<a href="https://a.example.test/1">outer <a href="https://b.example.test/2">inner</a> tail</a>',
                '<a href="https://a.example.test/1">outer inner</a> tail',
                'a nested anchor loses its tag, not its text',
            ],
            ['<a href="http://faq.example.test/x">read more</a>', '<a href="http://faq.example.test/x">read more</a>', 'plain http is a reachable page, not only https'],
            ['<A HREF="' . $url . '">read more</A>', '<a href="' . $url . '">read more</a>', 'an uppercase tag is markup too, not text'],
            ['<a href="  ' . $url . '  ">read more</a>', '<a href="' . $url . '">read more</a>', 'padding a stored href does not change the target'],
            ['<a href="&#106;avascript:alert(1)">read more</a>', 'read more', 'entity-encoding a script URL does not smuggle it past the scheme test'],
            ['Tea &amp; coffee & cake', 'Tea &amp; coffee &amp; cake', 'an entity already in the copy is left alone while a bare ampersand is escaped'],
            [
                '<a href="https://faq.example.test/x?a=1&amp;b=2">read more</a>',
                '<a href="https://faq.example.test/x?a=1&amp;b=2">read more</a>',
                'a two-parameter query string survives one decode and one re-encode unchanged',
            ],
            [
                "<a href='https://faq.example.test/x?q=\"z\"'>read more</a>",
                '<a href="https://faq.example.test/x?q=&quot;z&quot;">read more</a>',
                'a quote inside the href is encoded rather than closing the attribute',
            ],
            ['<a href="">read more</a>', 'read more', 'an empty href is no link'],
            ["<a href=''>read more</a>", 'read more', 'nor is an empty single-quoted one'],
            ['<a href="https://user:pw@evil.example.test">read more</a>', 'read more', 'userinfo lets the text before the @ pose as the host, so the link is dropped'],
            [
                '<a href="https://faq.example.test/x?to=a@b">read more</a>',
                '<a href="https://faq.example.test/x?to=a@b">read more</a>',
                'an @ past the authority is ordinary query text',
            ],
            [
                '<a href="https://faq.example.test?to=a@b">read more</a>',
                '<a href="https://faq.example.test?to=a@b">read more</a>',
                'a query opening straight off the authority ends it, so the @ after it is not userinfo',
            ],
            [
                '<a href="https://faq.example.test#@b">read more</a>',
                '<a href="https://faq.example.test#@b">read more</a>',
                'a fragment ends the authority the same way',
            ],
            [
                '<a href="' . $url . '" target="_BLANK" rel="NOOPENER">read more</a>',
                '<a href="' . $url . '" target="_blank" rel="noopener">read more</a>',
                'browsers read these keywords case-insensitively, so they are matched that way and re-emitted lowercased',
            ],
            [
                '<a href="' . $url . '" target="_blank">read more</a>',
                '<a href="' . $url . '" target="_blank" rel="noopener">read more</a>',
                'a new-tab link gets noopener whether or not the copy asked for it',
            ],
            [
                '<a href="' . $url . '" rel="noopener noreferrer">read more</a>',
                '<a href="' . $url . '" rel="noopener">read more</a>',
                'rel is read as a token set, so writing the stricter pair does not cost the link its noopener',
            ],
            [
                '<a href="' . $url . '" rel="NOOPENER">read more</a>',
                '<a href="' . $url . '" rel="noopener">read more</a>',
                'rel is matched case-insensitively even with no target to pair it with',
            ],
            ["caf\xC3\xA9 \xC0\xAF costs \xE2\x82\xAC5", "caf\u{00E9} \u{FFFD}\u{FFFD} costs \u{20AC}5", 'one malformed byte is substituted, not allowed to blank the whole run'],
            ["safe\x00ish", 'safeish', 'a control character cannot render and is dropped'],
            [
                'Pay in 30 days < see <a href="' . $url . '">terms</a>',
                'Pay in 30 days &lt; see <a href="' . $url . '">terms</a>',
                'a stray < is text and does not swallow the copy up to the next >',
            ],
            ['<img src=x>', '', 'copy that is only a dropped tag escapes to nothing at all'],
            [
                '<a href="HTTPS://faq.example.test/x">read more</a>',
                '<a href="HTTPS://faq.example.test/x">read more</a>',
                'browsers read the scheme case-insensitively, so an upper-case one is still a link',
            ],
            [
                '<a href="' . $url . '">read more</a  > and on',
                '<a href="' . $url . '">read more</a> and on',
                'whitespace inside the closing tag still closes the anchor, which would otherwise swallow the copy after it',
            ],
            [
                '<a href="javascript:alert(1)" href="' . $url . '">read more</a>',
                'read more',
                'a repeated attribute is read first-wins, so a second href cannot launder a script URL',
            ],
            [
                '<a href="' . $url . '" rel="nofollow" rel="noopener">read more</a>',
                '<a href="' . $url . '">read more</a>',
                'first-wins on rel too, so a second rel cannot add noopener the first did not ask for',
            ],
            [
                '<abbr href="' . $url . '">read more</abbr>',
                'read more',
                'a tag whose name merely starts with an a is not an anchor',
            ],
        ];
    }

    /**
     * The subtitle is re-escaped on every render, so a second pass has to be a
     * no-op - otherwise each render would re-encode the last one's entities.
     */
    private static function testEscapingIsIdempotent(): void
    {
        foreach (self::cases() as list($input, $expected, $description)) {
            TinyAssert::same($expected, WC_Twoinc_Helper::escape_anchor_only_html($expected), 'escaping twice changes the output: ' . $description);
        }
    }

    /**
     * The admin save gate. A value is rejected exactly when escaping
     * would change what the buyer sees - entity-encoding plain text is not a
     * change, so apostrophes and ampersands are not markup.
     */
    private static function testRendersUnchangedIgnoresEntityEncodingOnly(): void
    {
        $url = 'https://faq.example.test/x';

        // [input, renders unchanged, why].
        $cases = [
            ['', true, 'an empty subtitle is nothing to strip'],
            ['Pay later, interest free', true, 'plain copy renders verbatim'],
            ["Don't wait & save", true, 'an apostrophe and an ampersand are text the escaper only encodes'],
            ['2 < 3', true, 'a stray < is encoded as text, not treated as markup'],
            ['Tea &amp; coffee', true, 'copy that already carries an entity is left alone'],
            ['<a href="' . $url . '">read more</a>', true, 'the anchor the tile allows survives verbatim'],
            [
                '<a href="' . $url . '" target="_blank" rel="noopener">read more</a>',
                true,
                'so does the new-tab form this plugin itself emits',
            ],
            ['<b>Pay</b> later', false, 'a dropped tag changes what the buyer reads'],
            ['<a href="javascript:alert(1)">read more</a>', false, 'a link whose target is refused loses its anchor'],
            [
                '<a href="' . $url . '" target="_blank">read more</a>',
                false,
                'a new-tab link is rewritten to carry noopener, so it is not what was typed',
            ],
            ['<a href="' . $url . '" onclick="steal()">read more</a>', false, 'a dropped attribute is a change too'],
            ["safe\x00ish", false, 'a control character is removed'],
        ];

        foreach ($cases as list($input, $expected, $description)) {
            TinyAssert::same($expected, WC_Twoinc_Helper::renders_unchanged($input), $description);
        }
    }

    /**
     * An empty quoted value leaves its capture group absent, and the resulting
     * notice would be written into the middle of the checkout markup on a shop
     * with display_errors on.
     */
    private static function testAnEmptyAttributeValueRaisesNoWarning(): void
    {
        $raised = [];
        set_error_handler(static function ($severity, $message) use (&$raised) {
            $raised[] = $message;

            return true;
        });
        try {
            WC_Twoinc_Helper::escape_anchor_only_html('<a href="" target="" rel="">read more</a>');
        } finally {
            restore_error_handler();
        }

        TinyAssert::same([], $raised, 'escaping an empty attribute value raised: ' . implode('; ', $raised));
    }
}

/**
 * The subtitle is emitted through the anchor-only escaper, so copy that escaper
 * drops used to vanish at checkout with no merchant feedback. The save refuses
 * it instead.
 */
final class SubtitleSaveValidationSpec
{
    private const REJECTION = 'Subtitle accepts plain text only, with no links or other markup; "%s" would be shown as "%s".';

    public static function runAll(): void
    {
        $tests = [
            'testTheValidatorAcceptsOnlyWhatTheTileRendersUnchanged',
            'testARejectedSubtitleKeepsTheStoredValueAndReportsWhy',
            'testTheRejectionIsTranslated',
            'testASavedSubtitleIsGrandfatheredAndShownAsPlainText',
        ];
        foreach ($tests as $test) {
            self::$test();
            print("PASS SubtitleSaveValidationSpec::$test\n");
        }
    }

    private static function gateway(): WC_Twoinc
    {
        return new class () extends WC_Twoinc {
            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }
        };
    }

    private static function testTheValidatorAcceptsOnlyWhatTheTileRendersUnchanged(): void
    {
        $gateway = self::gateway();

        // [posted value, accepted value or null when refused, why].
        $cases = [
            ['Pay later, interest free', 'Pay later, interest free', 'plain copy saves unchanged'],
            ['  Pay later  ', 'Pay later', 'surrounding whitespace is trimmed, as every other text field is'],
            ["Don't wait & save", "Don't wait & save", 'an apostrophe and an ampersand are plain text, not markup'],
            ['<a href="https://faq.example.test/x">read more</a>', null, 'a link is refused: the subtitle is plain text'],
            ['<b>Pay</b> later', null, 'so is any other tag'],
            ['<a href="javascript:alert(1)">go</a>', null, 'and a script link'],
        ];

        foreach ($cases as list($posted, $expected, $description)) {
            $refusal = null;
            $actual = null;
            try {
                $actual = $gateway->validate_payment_subtitle_field('payment_subtitle', $posted);
            } catch (Exception $e) {
                $refusal = $e->getMessage();
            }

            if ($expected === null) {
                TinyAssert::same(
                    sprintf(
                        self::REJECTION,
                        esc_html($posted),
                        esc_html(trim(strip_tags($posted)))
                    ),
                    $refusal,
                    $description
                );
                continue;
            }

            TinyAssert::same(null, $refusal, $description . ' - must not be refused');
            TinyAssert::same($expected, $actual, $description);
        }
    }

    private static function testARejectedSubtitleKeepsTheStoredValueAndReportsWhy(): void
    {
        $gateway = self::gateway();
        $gateway->init_form_fields();
        $key = $gateway->get_option_key();
        $GLOBALS['__twoinc_test_options'][$key] = ['payment_subtitle' => 'Pay later, interest free'];
        $gateway->test_post_data = [
            $gateway->get_field_key('payment_subtitle') => '<b>Pay</b> later',
            $gateway->get_field_key('title') => 'Pay by invoice',
        ];
        $_POST = [];
        $GLOBALS['__twoinc_test_admin_errors'] = [];

        try {
            $gateway->process_admin_options();

            TinyAssert::same(
                'Pay later, interest free',
                $GLOBALS['__twoinc_test_options'][$key]['payment_subtitle'],
                'the refused subtitle must leave the stored one standing'
            );
            TinyAssert::same(
                [sprintf(self::REJECTION, esc_html('<b>Pay</b> later'), 'Pay later')],
                $GLOBALS['__twoinc_test_admin_errors'],
                'the merchant must be told why, on the settings page core would otherwise print a success notice on'
            );
        } finally {
            unset($GLOBALS['__twoinc_test_options'][$key]);
            $_POST = [];
        }
    }

    /** A subtitle saved with a link before the rule saves again unchanged, and the tile shows its words escaped (TWO-27109). */
    private static function testASavedSubtitleIsGrandfatheredAndShownAsPlainText(): void
    {
        $linked = 'Terms & <a href="https://faq.example.test/x">FAQ</a>';
        // [saved, posted, saved after, refused, tile shows, why]
        $cases = [
            [$linked, $linked, $linked, false, 'Terms &amp; FAQ', 'a linked subtitle saved earlier is let through and shown as its words'],
            [$linked, 'Terms & <b>FAQ</b>', $linked, true, 'Terms &amp; FAQ', 'an edit that still carries markup is refused'],
            ['', "Pay later <script>x</script>", '', true, null, 'new markup is refused'],
            ['', 'Pay later & save', 'Pay later & save', false, 'Pay later &amp; save', 'plain text is escaped, not interpreted'],
        ];
        foreach ($cases as [$saved, $posted, $want, $refused, $shown, $description]) {
            $gateway = self::gateway();
            $gateway->init_form_fields();
            $key = $gateway->get_option_key();
            $GLOBALS['__twoinc_test_options'][$key] = ['payment_subtitle' => $saved];
            $gateway->init_settings();
            $gateway->test_post_data = [$gateway->get_field_key('payment_subtitle') => $posted];
            $GLOBALS['__twoinc_test_admin_errors'] = [];
            try {
                $gateway->process_admin_options();
                TinyAssert::same($want, $GLOBALS['__twoinc_test_options'][$key]['payment_subtitle'] ?? null, $description);
                TinyAssert::same($refused, $GLOBALS['__twoinc_test_admin_errors'] !== [], $description . ': refusal');
                if ($shown !== null) {
                    $tile = self::gateway();
                    $tile->init_settings();
                    TinyAssert::same('<div class="twoinc-payment-subtitle">' . $shown . '</div>', $tile->get_pay_subtitle(), $description . ': tile');
                }
            } finally {
                unset($GLOBALS['__twoinc_test_options'][$key]);
            }
        }
    }

    /** A refusal the merchant cannot read is no better than the silent strip it replaces. */
    private static function testTheRejectionIsTranslated(): void
    {
        $languages = dirname(__DIR__, 2) . '/languages/';
        $msgid = 'Subtitle accepts plain text only, with no links or other markup; \"%1$s\" would be shown as \"%2$s\".';

        TinyAssert::true(
            strpos((string) file_get_contents($languages . 'twoinc-payment-gateway.pot'), $msgid) !== false,
            'the .pot is missing the subtitle rejection - regenerate it'
        );
        foreach (['nb_NO', 'nl_NL', 'sv_SE'] as $locale) {
            TinyAssert::true(
                strpos((string) file_get_contents($languages . 'twoinc-payment-gateway-' . $locale . '.po'), $msgid) !== false,
                "the $locale catalogue is missing the subtitle rejection"
            );
            TinyAssert::true(
                strpos((string) file_get_contents($languages . 'twoinc-payment-gateway-' . $locale . '.mo'), 'Subtitle accepts plain text') !== false,
                "the compiled $locale catalogue predates the subtitle rejection - recompile with msgfmt"
            );
        }
    }
}

/**
 * A captured company is replayed for the cart it was captured in and
 * the order it was captured on, and for nothing else.
 */
final class CaptureMemorySpec
{
    private const CAPTURED = ['company_id' => '923456789', 'company_name' => 'Invoice Holdings AS'];

    public static function runAll(): void
    {
        $tests = [
            'testTheCartTheCaptureWasMadeInReplaysIt',
            'testEmptyingTheCartEndsTheMemory',
            'testRemovingTheLastItemEndsTheMemory',
            'testRemovingOneOfSeveralItemsKeepsTheMemory',
            'testAnEmptyCartReplaysNothingWithNoHookInvolved',
            'testPlacingTheOrderEndsTheCartMemory',
            'testTheOrderBeingPaidReplaysItsOwnCompany',
            'testAStrangersOrderIsNeverReplayed',
            'testAnEmptyCartRefusesTheWrite',
            'testACaptureMadeOnTheOrderPayPageNeverReachesTheNextCart',
            'testAnOversizedCaptureIsBounded',
            'testACapturedNameKeepsItsPunctuation',
            'testTheMerchantSetCompanyPrefillsWhenNothingWasCaptured',
            'testACaptureNeverDestroysTheMerchantSetCompany',
            'testOrderingNeverWritesTheBuyersCompanyIntoTheProfile',
            'testTheWriterRefusesAnInvalidToken',
            'testAProfileSaveOmittingTheFieldsLeavesThemStanding',
            'testAProfileSaveStoresSanitisedText',
            'testAProfileSaveCanClearAField',
            'testTheCaptureCountryIsRememberedWithIt',
            'testACaptureRememberedWithNoCountryReplaysNone',
            'testTheMerchantSetCompanyTakesTheBuyersSavedCountry',
            'testTheOrderBeingPaidReplaysNoCountry',
            'testTheCaptureFieldsAreNeverKeptOnTheCustomer',
            'testTheCaptureFieldsAreNeverPrefilled',
        ];
        foreach ($tests as $test) {
            self::$test();
            print("PASS CaptureMemorySpec::$test\n");
        }
    }

    /** Given a capture in a live cart; When the checkout renders; Then it carries it. */
    private static function testTheCartTheCaptureWasMadeInReplaysIt(): void
    {
        self::liveCart();
        self::capture();

        $rendered = self::bootstrap();
        TinyAssert::same(self::CAPTURED['company_id'], $rendered['company_id'], 'the cart it was captured in replays it');
        TinyAssert::same(self::CAPTURED['company_name'], $rendered['billing_company'], 'the name is replayed with the number');
        self::reset();
    }

    /** Given a capture; When the cart is emptied; Then nothing replays it. */
    private static function testEmptyingTheCartEndsTheMemory(): void
    {
        self::liveCart();
        self::capture();

        TinyAssert::same(1, self::fireAtLoad('woocommerce_cart_emptied', true), 'loading the class must register the emptied hook');

        WC()->cart = new StubCart(0.0, 0.0, false);
        TinyAssert::same('', self::bootstrap()['company_id'], 'the cart that held the capture has ended');
        self::reset();
    }

    /** Given a capture; When the last item goes (classic AJAX or Store API, both core routes call remove_cart_item()); Then nothing replays it. */
    private static function testRemovingTheLastItemEndsTheMemory(): void
    {
        self::liveCart();
        self::capture();

        WC()->cart = new StubCart(0.0, 0.0, true);
        TinyAssert::same(1, self::fireAtLoad('woocommerce_cart_item_removed', 'item-key', WC()->cart), 'loading the class must register the item-removed hook');

        WC()->cart = new StubCart(0.0, 0.0, false);
        TinyAssert::same('', self::bootstrap()['company_id'], 'the cart the capture was made in is gone');
        self::reset();
    }

    /** Given a capture; When one of several items goes; Then the cart is the same cart. */
    private static function testRemovingOneOfSeveralItemsKeepsTheMemory(): void
    {
        self::liveCart();
        self::capture();

        self::fireAtLoad('woocommerce_cart_item_removed', 'item-key', WC()->cart);

        TinyAssert::same(self::CAPTURED['company_id'], self::bootstrap()['company_id'], 'removing one item does not end the cart');
        self::reset();
    }

    /** Given a capture and a cart emptied by a route that reached no hook; When the checkout renders; Then it replays nothing. */
    private static function testAnEmptyCartReplaysNothingWithNoHookInvolved(): void
    {
        self::liveCart();
        self::capture();

        WC()->cart = new StubCart(0.0, 0.0, true);
        TinyAssert::same('', self::bootstrap()['company_id'], 'an empty cart replays nothing');

        WC()->cart = new StubCart(0.0, 0.0, false);
        TinyAssert::same('', self::bootstrap()['company_id'], 'the read must clear it, not merely withhold it');
        self::reset();
    }

    /** Given a capture; When the order is placed; Then the next cart replays nothing, without the buyer reaching any page. */
    private static function testPlacingTheOrderEndsTheCartMemory(): void
    {
        self::liveCart();
        self::capture();
        $GLOBALS['__twoinc_test_wc_orders'] = [42 => self::placeableOrder()];
        $GLOBALS['__twoinc_test_notices'] = [];
        $GLOBALS['__twoinc_test_logs'] = [];
        $_POST = ['company_id' => self::CAPTURED['company_id'], 'company_name' => self::CAPTURED['company_name']];

        try {
            $gateway = self::placingGateway();
            $result = $gateway->process_payment(42);
            TinyAssert::same('success', $result['result'] ?? null, 'the order must have been placed');
            TinyAssert::same('', self::bootstrap()['company_id'], 'the cart is done and its memory with it');
        } finally {
            $_POST = [];
            self::reset();
        }
    }

    /** Given an order placed through the gateway; When its pay-for-order page renders; Then it replays that order's company, not the session's. */
    private static function testTheOrderBeingPaidReplaysItsOwnCompany(): void
    {
        self::liveCart();
        self::capture();
        $order = self::placeableOrder();
        $GLOBALS['__twoinc_test_wc_orders'] = [42 => $order];
        $GLOBALS['__twoinc_test_notices'] = [];
        $GLOBALS['__twoinc_test_logs'] = [];
        $_POST = ['company_id' => '811223344', 'company_name' => 'Second Company AS'];

        try {
            $result = self::placingGateway()->process_payment(42);
            TinyAssert::same('success', $result['result'] ?? null, 'the order must have been placed');

            $_POST = [];
            self::onTheOrderPayPage(42, $order);

            $rendered = self::bootstrap();
            TinyAssert::same('811223344', $rendered['company_id'], 'the order being paid replays the company it was placed with');
            TinyAssert::same('Second Company AS', $rendered['billing_company'], 'and the name it was placed with');
        } finally {
            $_POST = [];
            self::reset();
        }
    }

    /** Given someone else's order id; When the pay-for-order bootstrap runs; Then it discloses nothing. */
    private static function testAStrangersOrderIsNeverReplayed(): void
    {
        self::liveCart();
        $order = new StubOrder();
        $order->meta = ['company_id' => '811223344', 'company_name' => 'Second Company AS'];
        $GLOBALS['__twoinc_test_wc_orders'] = [42 => $order];
        $GLOBALS['__twoinc_test_query_vars'] = ['order-pay' => 42];

        try {
            $_GET = ['key' => 'wc_order_guessed'];
            $GLOBALS['__twoinc_test_object_caps'] = ['pay_for_order:42'];
            TinyAssert::same('', self::bootstrap()['company_id'], 'a wrong order key discloses no company');
            TinyAssert::same('', self::bootstrap()['billing_company'], 'nor a company name');

            $_GET = ['key' => $order->order_key];
            $GLOBALS['__twoinc_test_object_caps'] = [];
            TinyAssert::same('', self::bootstrap()['company_id'], 'a visitor who may not pay for the order discloses no company');
            TinyAssert::same('', self::bootstrap()['billing_company'], 'nor a company name');

            $GLOBALS['__twoinc_test_object_caps'] = ['pay_for_order:42'];
            TinyAssert::same('811223344', self::bootstrap()['company_id'], 'the buyer holding both still sees their own order');
        } finally {
            self::reset();
        }
    }

    /** Given no cart; When a capture is written; Then the cart the buyer starts next replays nothing. */
    private static function testAnEmptyCartRefusesTheWrite(): void
    {
        self::liveCart();
        WC()->cart = new StubCart(0.0, 0.0, true);
        self::capture();

        WC()->cart = new StubCart(100.0, 0.0, false);
        TinyAssert::same('', self::bootstrap()['company_id'], 'a capture belonging to no cart cannot be adopted by the next one');
        TinyAssert::same('', self::bootstrap()['billing_company'], 'nor its name');
        self::reset();
    }

    /** Given the pay-for-order page; When the bootstrap renders; Then the browser is told this page owns no cart memory. */
    private static function testACaptureMadeOnTheOrderPayPageNeverReachesTheNextCart(): void
    {
        self::liveCart();
        $order = new StubOrder();
        $GLOBALS['__twoinc_test_wc_orders'] = [42 => $order];

        try {
            TinyAssert::same(false, self::bootstrap()['order_pay'] ?? null, 'an ordinary checkout render owns its cart memory');

            self::onTheOrderPayPage(42, $order);
            TinyAssert::same(true, self::bootstrap()['order_pay'] ?? null, 'the pay-for-order page must stop the browser writing into the cart memory');
        } finally {
            self::reset();
        }
    }

    /** Given a company name WordPress slashed on its way into the POST; When it is captured; Then the checkout replays what the buyer picked. */
    private static function testACapturedNameKeepsItsPunctuation(): void
    {
        self::liveCart();
        $saved = $_POST;
        $_POST = ['company_id' => '923456789', 'company_name' => "O\\'Brien \\\"Holdings\\\" AS"];

        try {
            WC_Twoinc_Checkout::ajax_remember_company();

            TinyAssert::same(
                'O\'Brien "Holdings" AS',
                self::bootstrap()['billing_company'],
                "the replayed name must carry no slashes WordPress added"
            );
        } finally {
            $_POST = $saved;
            self::reset();
        }
    }

    /**
     * [what is posted, the country replayed, description]. TWO-26286: a replay names the country it was captured
     * under, so the browser never pairs the number with another one.
     */
    private static function testTheCaptureCountryIsRememberedWithIt(): void
    {
        $cases = [
            ['es', 'ES', 'a posted country is replayed upper-cased'],
            ['', '', 'no posted country replays none'],
            ['Spain', '', 'anything but a two-letter code replays none'],
        ];
        foreach ($cases as [$posted, $expected, $description]) {
            self::liveCart();
            $saved = $_POST;
            $_POST = self::CAPTURED + ['country' => $posted];
            try {
                WC_Twoinc_Checkout::ajax_remember_company();
                TinyAssert::same($expected, self::bootstrap()['company_country'] ?? null, $description);
            } finally {
                $_POST = $saved;
                self::reset();
            }
        }
    }

    /** Given a capture remembered before the country was kept; When the checkout renders; Then it names no country. */
    private static function testACaptureRememberedWithNoCountryReplaysNone(): void
    {
        self::liveCart();
        WC_Twoinc_Buyer_State::set(WC_Twoinc_Buyer_State::CAPTURED_COMPANY, self::CAPTURED);

        $rendered = self::bootstrap();
        TinyAssert::same(self::CAPTURED['company_id'], $rendered['company_id'], 'the number still reaches the browser');
        TinyAssert::same('', $rendered['company_country'] ?? null, 'with no country, which the browser refuses to replay');
        self::reset();
    }

    /** Given a merchant-set company; When the checkout renders; Then it is taken as the buyer's saved billing country's. */
    private static function testTheMerchantSetCompanyTakesTheBuyersSavedCountry(): void
    {
        self::liveCart();
        $GLOBALS['__twoinc_test_user_id'] = 7;
        $GLOBALS['__twoinc_test_user_meta'] = [7 => [
            WC_Twoinc_Brand::prefixed_name('company_id') => '811223344',
            WC_Twoinc_Brand::prefixed_name('billing_company') => 'Second Company AS',
            'billing_country' => 'no',
        ]];

        TinyAssert::same('NO', self::bootstrap()['company_country'] ?? null, 'the buyer saved billing country');
        self::reset();
    }

    /** Given the pay-for-order page, which has no billing country to judge against; When it renders; Then the order's company carries none. */
    private static function testTheOrderBeingPaidReplaysNoCountry(): void
    {
        self::liveCart();
        $order = new StubOrder();
        $order->meta = ['company_id' => '811223344', 'company_name' => 'Second Company AS'];
        $GLOBALS['__twoinc_test_wc_orders'] = [42 => $order];

        try {
            self::onTheOrderPayPage(42, $order);
            $rendered = self::bootstrap();
            TinyAssert::same('811223344', $rendered['company_id'], 'the order company is replayed');
            TinyAssert::same('', $rendered['company_country'] ?? null, 'with no country');
        } finally {
            self::reset();
        }
    }

    /**
     * Given a checkout saving the customer; When core has copied the posted capture fields onto it; Then none of
     * them is kept, so no later checkout can replay a company number under a moved address (TWO-26286).
     */
    private static function testTheCaptureFieldsAreNeverKeptOnTheCustomer(): void
    {
        $customer = new class () {
            public $meta = [
                'shipping_company_id' => '00000001',
                'shipping_company_display' => 'Fake Widgets Test Ltd',
                'billing_company_display' => 'Fake Widgets Test Ltd',
                'shipping_company' => 'Fake Widgets Test Ltd',
            ];

            public function delete_meta_data($key)
            {
                unset($this->meta[$key]);
            }
        };

        WC_Twoinc_Checkout::keep_capture_fields_off_customer($customer);

        TinyAssert::same(['shipping_company' => 'Fake Widgets Test Ltd'], $customer->meta, 'only the native company line is kept');
    }

    /** [field, value core would prefill, value rendered, description] */
    private static function testTheCaptureFieldsAreNeverPrefilled(): void
    {
        $cases = [
            ['shipping_company_id', null, '', 'a delivery company number'],
            ['shipping_company_display', null, '', 'the delivery company shown'],
            ['billing_company_display', null, '', 'the billing company shown'],
            ['shipping_company', null, null, 'the native company line is left to core'],
            ['billing_email', 'buyer@example.test', 'buyer@example.test', 'any other field is left alone'],
        ];
        foreach ($cases as [$field, $value, $expected, $description]) {
            TinyAssert::same($expected, WC_Twoinc_Checkout::never_prefill_capture_fields($value, $field), $description);
        }
    }

    /** Given a capture far longer than any company name; When it is written; Then the session row stays bounded. */
    private static function testAnOversizedCaptureIsBounded(): void
    {
        self::liveCart();
        $saved = $_POST;
        $_POST = ['company_id' => str_repeat('9', 5000), 'company_name' => str_repeat('A', 5000)];

        try {
            WC_Twoinc_Checkout::ajax_remember_company();

            $rendered = self::bootstrap();
            TinyAssert::same(100, strlen($rendered['company_id']), 'the number is capped before it reaches the session');
            TinyAssert::same(100, strlen($rendered['billing_company']), 'and so is the name');
        } finally {
            $_POST = $saved;
            self::reset();
        }
    }

    /** Given a company a merchant typed into the profile; When any checkout renders; Then it prefills. */
    private static function testTheMerchantSetCompanyPrefillsWhenNothingWasCaptured(): void
    {
        self::liveCart();
        $GLOBALS['__twoinc_test_user_id'] = 7;
        $GLOBALS['__twoinc_test_user_meta'] = [7 => [
            WC_Twoinc_Brand::prefixed_name('company_id') => '811223344',
            WC_Twoinc_Brand::prefixed_name('billing_company') => 'Second Company AS',
        ]];

        $rendered = self::bootstrap();
        TinyAssert::same('811223344', $rendered['company_id'], 'a merchant-set company prefills');
        TinyAssert::same('Second Company AS', $rendered['billing_company'], 'with its name');
        self::reset();
    }

    /** Given a merchant-set company; When the buyer captures another one and that cart ends; Then the merchant's is untouched. */
    private static function testACaptureNeverDestroysTheMerchantSetCompany(): void
    {
        self::liveCart();
        $GLOBALS['__twoinc_test_user_id'] = 7;
        $GLOBALS['__twoinc_test_user_meta'] = [7 => [
            WC_Twoinc_Brand::prefixed_name('company_id') => '811223344',
            WC_Twoinc_Brand::prefixed_name('billing_company') => 'Second Company AS',
        ]];
        self::capture();

        TinyAssert::same(self::CAPTURED['company_id'], self::bootstrap()['company_id'], 'the capture answers for its own cart');

        self::fireAtLoad('woocommerce_cart_emptied', true);
        TinyAssert::same('811223344', self::bootstrap()['company_id'], 'the merchant-set company outlives the cart that overrode it');
        self::reset();
    }

    /** Given a signed-in buyer capturing a company; When the order is placed; Then the profile keeps no record of it. */
    private static function testOrderingNeverWritesTheBuyersCompanyIntoTheProfile(): void
    {
        self::liveCart();
        $GLOBALS['__twoinc_test_wc_orders'] = [42 => self::placeableOrder()];
        $GLOBALS['__twoinc_test_notices'] = [];
        $GLOBALS['__twoinc_test_logs'] = [];
        $GLOBALS['__twoinc_test_user_id'] = 7;
        $GLOBALS['__twoinc_test_user_meta'] = [7 => []];
        $_POST = ['company_id' => self::CAPTURED['company_id'], 'company_name' => self::CAPTURED['company_name']];

        try {
            self::placingGateway()->process_payment(42);

            $meta = $GLOBALS['__twoinc_test_user_meta'][7] ?? [];
            TinyAssert::same(null, $meta[WC_Twoinc_Brand::prefixed_name('company_id')] ?? null, 'the buyer capture must not reach the merchant prefill');
            TinyAssert::same(null, $meta[WC_Twoinc_Brand::prefixed_name('billing_company')] ?? null, 'nor its name');
        } finally {
            $_POST = [];
            self::reset();
        }
    }

    /** The one writer is the one place a forged request would reach. */
    private static function testTheWriterRefusesAnInvalidToken(): void
    {
        self::liveCart();
        $GLOBALS['__twoinc_test_ajax_referer_ok'] = false;
        $_POST = ['company_id' => self::CAPTURED['company_id'], 'company_name' => self::CAPTURED['company_name']];

        try {
            WC_Twoinc_Checkout::ajax_remember_company();
            TinyAssert::same(false, $GLOBALS['__twoinc_test_ajax_json']['success'] ?? null, 'a bad token is refused');
            TinyAssert::same('', self::bootstrap()['company_id'], 'and nothing is remembered');
        } finally {
            $GLOBALS['__twoinc_test_ajax_referer_ok'] = true;
            $_POST = [];
            self::reset();
        }
    }

    /** Given a profile form that carries no company fields (a password change on a stripped form); When it is saved; Then the stored company survives. */
    private static function testAProfileSaveOmittingTheFieldsLeavesThemStanding(): void
    {
        $GLOBALS['__twoinc_test_user_meta'] = [7 => [
            WC_Twoinc_Brand::prefixed_name('company_id') => '811223344',
            WC_Twoinc_Brand::prefixed_name('billing_company') => 'Second Company AS',
        ]];
        $GLOBALS['__twoinc_test_object_caps'] = ['edit_user:7'];
        $_POST = ['_wpnonce' => wp_create_nonce('update-user_7')];

        try {
            WC_Twoinc::save_user_meta(7);

            $meta = $GLOBALS['__twoinc_test_user_meta'][7] ?? [];
            TinyAssert::same('811223344', $meta[WC_Twoinc_Brand::prefixed_name('company_id')] ?? null, 'a form that never offered the field cannot empty it');
            TinyAssert::same('Second Company AS', $meta[WC_Twoinc_Brand::prefixed_name('billing_company')] ?? null, 'nor its name');
        } finally {
            $_POST = [];
            $GLOBALS['__twoinc_test_object_caps'] = [];
            self::reset();
        }
    }

    /**
     * These four rows are echoed back into the checkout bootstrap, and WordPress
     * slashes every POST value on the way in.
     */
    private static function testAProfileSaveStoresSanitisedText(): void
    {
        $GLOBALS['__twoinc_test_user_meta'] = [7 => []];
        $GLOBALS['__twoinc_test_object_caps'] = ['edit_user:7'];
        $_POST = [
            '_wpnonce' => wp_create_nonce('update-user_7'),
            'twoinc_company_id' => '<script>alert(1)</script>811223344',
            'twoinc_billing_company' => "O\\'Brien <b>Holdings</b> AS",
            'twoinc_department' => 'Fin<script>x</script>ance',
            'twoinc_project' => "Rollout \\\"Q3\\\"",
        ];

        try {
            WC_Twoinc::save_user_meta(7);

            $meta = $GLOBALS['__twoinc_test_user_meta'][7] ?? [];
            $expected = [
                'company_id' => 'alert(1)811223344',
                'billing_company' => "O'Brien Holdings AS",
                'department' => 'Finxance',
                'project' => 'Rollout "Q3"',
            ];
            foreach ($expected as $name => $value) {
                TinyAssert::same(
                    $value,
                    $meta[WC_Twoinc_Brand::prefixed_name($name)] ?? null,
                    "$name must reach storage as the merchant typed it, stripped of markup and of WordPress's slashes"
                );
            }
        } finally {
            $_POST = [];
            $GLOBALS['__twoinc_test_object_caps'] = [];
            self::reset();
        }
    }

    /** Given a stored company; When the merchant submits the field empty; Then it is cleared, not kept. */
    private static function testAProfileSaveCanClearAField(): void
    {
        $GLOBALS['__twoinc_test_user_meta'] = [7 => [
            WC_Twoinc_Brand::prefixed_name('company_id') => '811223344',
            WC_Twoinc_Brand::prefixed_name('billing_company') => 'Second Company AS',
        ]];
        $GLOBALS['__twoinc_test_object_caps'] = ['edit_user:7'];
        $_POST = [
            '_wpnonce' => wp_create_nonce('update-user_7'),
            'twoinc_company_id' => '',
            'twoinc_billing_company' => '',
        ];

        try {
            WC_Twoinc::save_user_meta(7);

            $meta = $GLOBALS['__twoinc_test_user_meta'][7] ?? [];
            TinyAssert::same('', $meta[WC_Twoinc_Brand::prefixed_name('company_id')] ?? null, 'an emptied field is an instruction to clear it');
            TinyAssert::same('', $meta[WC_Twoinc_Brand::prefixed_name('billing_company')] ?? null, 'and so is its name');
        } finally {
            $_POST = [];
            $GLOBALS['__twoinc_test_object_caps'] = [];
            self::reset();
        }
    }

    /**
     * Fires a hook through the registrations that LOADING WC_Twoinc_Checkout
     * made, so a registration not made is a hook that fires nothing.
     *
     * @return int how many listeners ran
     */
    private static function fireAtLoad(string $hook, ...$args): int
    {
        $registered = $GLOBALS['__twoinc_test_filters_at_load'][$hook] ?? [];
        foreach ($registered as $entry) {
            call_user_func_array($entry['cb'], $args);
        }

        return count($registered);
    }

    private static function liveCart(): void
    {
        self::reset();
        WC()->session = new StubSession();
        WC()->cart = new StubCart(100.0, 0.0, false);
    }

    /** The one writer, driven through the endpoint the browser posts to. */
    private static function capture(): void
    {
        $saved = $_POST;
        $_POST = ['company_id' => self::CAPTURED['company_id'], 'company_name' => self::CAPTURED['company_name']];
        WC_Twoinc_Checkout::ajax_remember_company();
        $_POST = $saved;
    }

    private static function bootstrap(): array
    {
        $method = new ReflectionMethod(WC_Twoinc_Checkout::class, 'prepare_twoinc_object');
        // Required below PHP 8.1, where the suite still runs.
        $method->setAccessible(true);
        $rendered = $method->invoke(new WC_Twoinc_Checkout(self::placingGateway()), []);

        // An absent key and a blank one are one state to the browser, which reads both as no company.
        return array_merge(['company_id' => '', 'billing_company' => ''], $rendered);
    }

    /** The request core's pay template would accept: right order, right key, right buyer. */
    private static function onTheOrderPayPage(int $order_id, $order): void
    {
        $GLOBALS['__twoinc_test_query_vars'] = ['order-pay' => $order_id];
        $GLOBALS['__twoinc_test_object_caps'] = ['pay_for_order:' . $order_id];
        $_GET = ['key' => $order->order_key];
    }

    private static function reset(): void
    {
        $_GET = [];
        $GLOBALS['__twoinc_test_object_caps'] = [];
        $GLOBALS['__twoinc_test_query_vars'] = [];
        $GLOBALS['__twoinc_test_user_id'] = 0;
        $GLOBALS['__twoinc_test_user_meta'] = [];
        $GLOBALS['__twoinc_test_wc_orders'] = [];
        WC()->session = new StubSession();
        WC()->cart = new StubCart(100.0, 0.0, false);
    }

    private static function placeableOrder()
    {
        $order = new class extends StubOrder {
            public function update_meta_data($key, $value)
            {
                $this->meta[$key] = $value;
            }

            public function save()
            {
            }

            public function set_billing_country($value)
            {
            }

            public function set_billing_company($value)
            {
            }

            public function set_billing_phone($value)
            {
            }
        };
        $order->payment_method = WC_Twoinc_Brand::get('gateway_id');

        return $order;
    }

    private static function placingGateway()
    {
        return new class () extends WC_Twoinc {
            public $icon = '';

            public $response = [
                'response' => ['code' => 200],
                'body' => '{"id":"two-1","status":"APPROVED","state":"VERIFIED","payment_url":"https://pay.example/1","merchant_urls":{"merchant_confirmation_url":"https://shop.example/thanks"}}',
            ];

            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
            }

            public function get_merchant_id()
            {
                return 'mid';
            }

            public function get_merchant_available_terms(): array
            {
                return [30];
            }

            public function get_option($key, $empty_value = null)
            {
                if ($key === 'payment_terms_days') {
                    return [30];
                }
                return $key === 'api_key' ? 'key' : ($empty_value ?? '');
            }

            public function get_supported_buyer_countries()
            {
                return null;
            }

            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                return $this->response;
            }
        };
    }
}

final class ProductPromoSpec
{
    public static function runAll(): void
    {
        $tests = [
            'testTheDefaultCopyIsTheCheckoutPhraseSoTheTwoSurfacesCannotDrift',
            'testAnOverrideWins',
            'testAWhitespaceOnlyOverrideFallsBackIncludingUnicodeWhitespace',
            'testANonScalarStoredValueReadsAsAbsentRatherThanFatalling',
            'testTheBrandLabelNamesTheProduct',
            'testAnUnusableBrandNameWithdrawsTheBadgeRatherThanLeavingItUnattributed',
            'testAThrowingVerificationWithdrawsTheMessageNotThePage',
            'testAnEmptyBuyerCountryAllowlistWithholdsTheBadge',
            'testTheDecisionNeverConstructsTheGateway',
        ];
        foreach ($tests as $test) {
            self::$test();
            print("PASS ProductPromoSpec::$test\n");
        }
    }

    /**
     * The settings array is what production reads, so a fixture holding the
     * raw stored value exercises the real path - including the shapes a
     * string-typed fixture cannot express.
     */
    private static function withStoredMessage($stored): string
    {
        return WC_Twoinc_Product_Promo::get_message(['product_page_message' => $stored]);
    }

    /** Opted in, with a key nobody has a cached verdict for. */
    private static function optedInSettings(): array
    {
        return [
            'enabled' => 'yes',
            'product_page_message_enabled' => 'yes',
            'api_key' => 'a-key-with-no-cached-verdict',
        ];
    }

    private static function testTheDefaultCopyIsTheCheckoutPhraseSoTheTwoSurfacesCannotDrift(): void
    {
        TinyAssert::same(
            'Buy now, receive your goods, pay your invoice later.',
            self::withStoredMessage(''),
            'the default is the phrase the checkout tile already ships, so it needs no translation of its own'
        );
    }

    private static function testAnOverrideWins(): void
    {
        TinyAssert::same('Pay us later', self::withStoredMessage('  Pay us later  '), 'an override is trimmed and wins');
    }

    private static function testAWhitespaceOnlyOverrideFallsBackIncludingUnicodeWhitespace(): void
    {
        $default = 'Buy now, receive your goods, pay your invoice later.';
        $cases = [
            '   ' => 'ordinary spaces',
            "\t\n" => 'tab and newline',
            "\u{00A0}\u{00A0}" => 'nonbreaking spaces, which trim() leaves behind',
            "\u{3000}" => 'an ideographic space',
            "\u{FEFF}" => 'a zero-width no-break space',
        ];
        foreach ($cases as $stored => $description) {
            TinyAssert::same($default, self::withStoredMessage($stored), $description);
        }
    }

    /**
     * An import or a hand-edited option can store an array here. Casting one
     * to string is a warning that can surface as a fatal on the product page,
     * so a non-scalar reads as absent.
     */
    private static function testANonScalarStoredValueReadsAsAbsentRatherThanFatalling(): void
    {
        $default = 'Buy now, receive your goods, pay your invoice later.';
        foreach ([['Pay us later'], ['a' => ['b' => 'c']], null, new stdClass()] as $stored) {
            TinyAssert::same($default, self::withStoredMessage($stored), 'a non-scalar stored value reads as absent');
        }
    }

    /**
     * A brand with neither a usable mark nor a usable name must render
     * nothing: a bare financing sentence attributes the offer to nobody.
     */
    private static function testAnUnusableBrandNameWithdrawsTheBadgeRatherThanLeavingItUnattributed(): void
    {
        foreach (['', '   ', "\u{00A0}", ['array'], null] as $name) {
            TinyAssert::same(
                '',
                WC_Twoinc_Product_Promo::get_brand_label_from($name),
                'an unusable brand name resolves to empty, which withdraws the badge'
            );
        }
    }

    /**
     * A malformed stored key makes verification throw, and this renders on a
     * product page — the message goes, not the page.
     */
    /**
     * An imported array where a key belongs makes md5() throw inside the
     * transient lookup. That takes the message, never the product page.
     */
    private static function testAThrowingVerificationWithdrawsTheMessageNotThePage(): void
    {
        $settings = self::optedInSettings();
        $settings['api_key'] = ['imported' => 'array'];

        TinyAssert::same(
            false,
            WC_Twoinc_Product_Promo::is_visible($settings),
            'a throwing verification withholds the message instead of fatalling the product page'
        );
    }

    /**
     * Constructing the gateway runs init_form_fields(), whose payment-term
     * options refresh the merchant record. No render path may, so the whole
     * decision is answered from stored options and the verdict transient.
     */
    private static function testTheDecisionNeverConstructsTheGateway(): void
    {
        $GLOBALS['__twoinc_test_http_calls'] = [];

        TinyAssert::same(
            true,
            WC_Twoinc_Product_Promo::is_visible(self::optedInSettings()),
            'an opted-in shop renders on a cold verdict cache'
        );

        TinyAssert::same(
            0,
            count($GLOBALS['__twoinc_test_http_calls']),
            'and reaches the network not once while deciding'
        );
    }

    /**
     * An allowlist that is present but empty satisfies no country, so the
     * gateway is withdrawn at every checkout. The badge must not advertise a
     * method nobody can reach. An absent allowlist is not a restriction.
     */
    private static function testAnEmptyBuyerCountryAllowlistWithholdsTheBadge(): void
    {
        $settings = self::optedInSettings();
        $option = WC_Twoinc_Brand::prefixed_name('supported_buyer_countries');

        foreach (
            [
                ['[]', false, 'an empty allowlist reaches no buyer, so nothing is advertised'],
                ['["NO"]', true, 'a real allowlist is a cart-time question, not a product-page one'],
                ['', true, 'no allowlist at all is no restriction'],
            ] as [$cached, $expected, $why]
        ) {
            update_option($option, $cached);
            TinyAssert::same($expected, WC_Twoinc_Product_Promo::is_visible($settings), $why);
        }

        delete_option($option);
    }

    private static function testTheBrandLabelNamesTheProduct(): void
    {
        TinyAssert::same(
            (string) WC_Twoinc_Brand::get('product_name'),
            WC_Twoinc_Product_Promo::get_brand_label(),
            'the label is the brand product name, so the mark has alternative text and a markless brand is still attributed'
        );
    }
}


/**
 * The product-page buy button (TWO-25800).
 *
 * A separate feature from the promotional message, with its own switch, so
 * the first thing worth pinning is that neither switch turns the other on.
 *
 * The button is a submit control inside WooCommerce's own add-to-cart form,
 * which is why the chosen variation and quantity survive: core adds the item
 * from the fields its own button posts, and this feature only decides where
 * the buyer goes afterwards. That is what these specs exercise — the gates
 * and the redirect — rather than re-testing core's add to cart.
 */
final class ProductButtonSpec
{
    public static function runAll(): void
    {
        $tests = [
            'testOffByDefault',
            'testTheTwoProductPageSwitchesAreIndependent',
            'testEverySharedGateWithholdsOnItsOwn',
            'testAnUnrecognisedSwitchValueReadsAsOffRatherThanOn',
            'testTheLabelNamesTheBrandAndIsNotHardcoded',
            'testAnUnusableBrandNameWithdrawsTheButton',
            'testAnOrdinaryAddToCartIsLeftAlone',
            'testTheButtonRedirectsToCheckoutAndPreselectsTheGateway',
            'testAnOptedOutShopNeitherRedirectsNorTouchesTheSession',
            'testTheDecisionNeverReachesTheNetwork',
            'testTheBlocksPreselectIsCarriedByTheDestinationNotStoredState',
            'testTheRedirectCarriesTheIntentToTheCheckout',
            'testTheFilterOnlyActsWhenSomethingWasActuallyAdded',
            'testTheMarkupCarriesTheFieldCoreActuallyReads',
            'testAnExternalProductRendersNoButton',
            'testAGroupedProductIsJudgedByItsChildren',
            'testTheMarkerIsConsumedEvenWhereTheMethodIsNotOffered',
            'testAnUnavailableMethodDoesNotStayChosenAndCarryItsSurcharge',
            'testTheMarkCarriesTheBrandAndTheTextIsOnlyTheFragment',
            'testABrandWithNoMarkKeepsTheNameAsText',
        ];
        foreach ($tests as $test) {
            self::$test();
            print("PASS ProductButtonSpec::$test\n");
        }
    }

    private static function reset(): void
    {
        $GLOBALS['__twoinc_test_product'] = new StubProduct();
        $GLOBALS['__twoinc_test_http_calls'] = [];
        WC()->session = new StubSession();
        unset($_REQUEST[WC_Twoinc_Product_Button::TRIGGER_FIELD]);
        delete_option(WC_Twoinc_Brand::prefixed_name('supported_buyer_countries'));
    }

    /** Opted in, with a key nobody has a cached verdict for. */
    private static function optedInSettings(): array
    {
        return [
            'enabled' => 'yes',
            'product_page_button_enabled' => 'yes',
            'api_key' => 'a-key-with-no-cached-verdict',
        ];
    }

    /** The whole point of an opt-in: an upgrade renders no purchase control. */
    private static function testOffByDefault(): void
    {
        self::reset();

        TinyAssert::same(
            false,
            WC_Twoinc_Product_Button::is_visible(['enabled' => 'yes', 'api_key' => 'k']),
            'nothing stored means no button'
        );
    }

    /**
     * Two features, two switches. A shop that wanted the message must not
     * acquire a purchase control it never asked for, and vice versa.
     */
    private static function testTheTwoProductPageSwitchesAreIndependent(): void
    {
        self::reset();
        $base = ['enabled' => 'yes', 'api_key' => 'k'];

        $messageOnly = array_merge($base, ['product_page_message_enabled' => 'yes']);
        TinyAssert::same(
            false,
            WC_Twoinc_Product_Button::is_visible($messageOnly),
            'the message switch alone does not render the button'
        );

        $buttonOnly = array_merge($base, ['product_page_button_enabled' => 'yes']);
        TinyAssert::same(
            false,
            WC_Twoinc_Product_Promo::is_visible($buttonOnly),
            'the button switch alone does not render the message'
        );
        TinyAssert::same(
            true,
            WC_Twoinc_Product_Button::is_visible($buttonOnly),
            'and the button switch does render the button'
        );
    }

    /**
     * The shared gates, each load-bearing on its own. A purchase control for a
     * method the buyer cannot use is worse than no control.
     */
    private static function testEverySharedGateWithholdsOnItsOwn(): void
    {
        self::reset();

        $off = self::optedInSettings();
        $off['enabled'] = 'no';
        TinyAssert::same(false, WC_Twoinc_Product_Button::is_visible($off), 'the gateway itself is off');

        $noKey = self::optedInSettings();
        $noKey['api_key'] = '';
        TinyAssert::same(false, WC_Twoinc_Product_Button::is_visible($noKey), 'no key at all is definitive');

        $rejected = self::optedInSettings();
        set_transient(WC_Twoinc::verification_cache_key($rejected['api_key']), ['status' => 'invalid_key']);
        TinyAssert::same(
            false,
            WC_Twoinc_Product_Button::is_visible($rejected),
            'a key Two rejected withholds the button'
        );
        delete_transient(WC_Twoinc::verification_cache_key($rejected['api_key']));

        // A transient blip is NOT definitive and must change nothing.
        $blip = self::optedInSettings();
        set_transient(WC_Twoinc::verification_cache_key($blip['api_key']), ['status' => 'unreachable']);
        TinyAssert::same(
            true,
            WC_Twoinc_Product_Button::is_visible($blip),
            'a transient outage leaves the button up, as it leaves the method on offer'
        );
        delete_transient(WC_Twoinc::verification_cache_key($blip['api_key']));

        update_option(WC_Twoinc_Brand::prefixed_name('supported_buyer_countries'), '[]');
        TinyAssert::same(
            false,
            WC_Twoinc_Product_Button::is_visible(self::optedInSettings()),
            'an allowlist that reaches no country withholds the button'
        );
        delete_option(WC_Twoinc_Brand::prefixed_name('supported_buyer_countries'));
    }

    /**
     * An imported or hand-edited option can hold anything. Whatever it holds,
     * it must not be the thing that switches a purchase control ON.
     */
    private static function testAnUnrecognisedSwitchValueReadsAsOffRatherThanOn(): void
    {
        foreach ([['1'], ['true'], ['on'], [1], [true], [['yes']]] as $case) {
            self::reset();
            $settings = self::optedInSettings();
            $settings['product_page_button_enabled'] = $case[0];

            TinyAssert::same(
                false,
                WC_Twoinc_Product_Button::is_visible($settings),
                'a value outside yes/no reads as off: ' . var_export($case[0], true)
            );
        }
    }

    private static function testTheLabelNamesTheBrandAndIsNotHardcoded(): void
    {
        self::reset();

        TinyAssert::same(
            'Buy with Acme Credit',
            WC_Twoinc_Product_Button::get_label('Acme Credit'),
            'a brand overlay gets its own name in the label'
        );

        TinyAssert::same(
            'Buy with ' . (string) WC_Twoinc_Brand::get('product_name'),
            WC_Twoinc_Product_Button::get_label(),
            'and the default label names the active brand'
        );
    }

    /**
     * A purchase control nobody can attribute has no business on a page, and
     * `is_visible()` withholds on exactly this resolving to empty.
     */
    private static function testAnUnusableBrandNameWithdrawsTheButton(): void
    {
        foreach (['', '   ', "\u{00A0}", ['array'], null] as $name) {
            TinyAssert::same(
                '',
                WC_Twoinc_Storefront_Gate::brand_label_from($name),
                'an unusable brand name resolves to empty, which withdraws the button'
            );
        }
    }

    /**
     * The redirect filter runs on EVERY add to cart in the shop. An ordinary
     * Add to Basket must be untouched, or every shop that enables this feature
     * loses its normal add-to-cart behaviour.
     */
    private static function testAnOrdinaryAddToCartIsLeftAlone(): void
    {
        self::reset();
        update_option(
            'woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings',
            self::optedInSettings()
        );

        $url = WC_Twoinc_Product_Button::redirect_after_add('https://shop.example/cart/', new StubProduct());

        TinyAssert::same(
            'https://shop.example/cart/',
            $url,
            'no trigger field means core decides where the buyer goes'
        );
        TinyAssert::same(
            null,
            WC()->session->get('chosen_payment_method'),
            'and nothing is written to the session'
        );

        delete_option('woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings');
    }

    private static function testTheButtonRedirectsToCheckoutAndPreselectsTheGateway(): void
    {
        self::reset();
        update_option(
            'woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings',
            self::optedInSettings()
        );
        $_REQUEST[WC_Twoinc_Product_Button::TRIGGER_FIELD] = '1';

        $url = WC_Twoinc_Product_Button::redirect_after_add('https://shop.example/cart/', new StubProduct());

        TinyAssert::same(
            true,
            strpos($url, 'https://shop.example/checkout/') === 0,
            'the buyer lands on checkout'
        );
        TinyAssert::same(
            WC_Twoinc_Brand::get('gateway_id'),
            WC()->session->get('chosen_payment_method'),
            'with this gateway already chosen, through the key core itself reads'
        );

        delete_option('woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings');
    }

    /**
     * A crafted request carrying the trigger field against a shop that never
     * enabled this must change nothing at all.
     */
    private static function testAnOptedOutShopNeitherRedirectsNorTouchesTheSession(): void
    {
        self::reset();
        update_option(
            'woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings',
            ['enabled' => 'yes', 'api_key' => 'k']
        );
        $_REQUEST[WC_Twoinc_Product_Button::TRIGGER_FIELD] = '1';

        $url = WC_Twoinc_Product_Button::redirect_after_add('https://shop.example/cart/', new StubProduct());

        TinyAssert::same('https://shop.example/cart/', $url, 'an opted-out shop redirects nowhere new');
        TinyAssert::same(
            null,
            WC()->session->get('chosen_payment_method'),
            'and no payment method is chosen on the buyer behalf'
        );

        delete_option('woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings');
    }

    /**
     * Constructing the gateway runs init_form_fields(), whose payment-term
     * options refresh the merchant record. No render path may, and a product
     * page is the busiest render path in the shop.
     */
    private static function testTheDecisionNeverReachesTheNetwork(): void
    {
        self::reset();

        TinyAssert::same(
            true,
            WC_Twoinc_Product_Button::is_visible(self::optedInSettings()),
            'an opted-in shop renders on a cold verdict cache'
        );
        TinyAssert::same(
            0,
            count($GLOBALS['__twoinc_test_http_calls']),
            'and reaches the network not once while deciding'
        );
    }

    private static function renderedMarkup(): string
    {
        ob_start();
        WC_Twoinc_Product_Button::render();
        return (string) ob_get_clean();
    }

    /**
     * A browser submits ONLY the activated submit control, and core puts
     * `add-to-cart` on its own button for a simple product. A button named
     * anything else posts no `add-to-cart`, WC_Form_Handler returns early,
     * nothing reaches the cart and the redirect filter never runs — the whole
     * feature silently does nothing on the commonest product type.
     *
     * So the button has to BE the add-to-cart control, and the marker has to
     * travel somewhere a submit button can still carry it.
     */
    private static function testTheMarkupCarriesTheFieldCoreActuallyReads(): void
    {
        self::reset();
        $GLOBALS['__twoinc_test_is_singular'] = true;
        update_option(
            'woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings',
            self::optedInSettings()
        );

        $html = self::renderedMarkup();

        TinyAssert::same(
            true,
            strpos($html, 'name="add-to-cart" value="4242"') !== false,
            'the button IS the add-to-cart control, carrying the product id core reads'
        );
        TinyAssert::same(
            true,
            strpos($html, 'twoinc_buy_now=1') !== false,
            'and the marker travels in formaction, the one place left to it'
        );

        delete_option('woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings');
        unset($GLOBALS['__twoinc_test_is_singular']);
    }

    /**
     * An external product's form is a GET to the merchant's third-party URL,
     * so a button inside it would take the buyer off the shop entirely.
     */
    /**
     * The brand appears exactly once, and the mark is what carries it.
     *
     * The rendered markup is written to a fixture the Jest suite reads, so the
     * accessible-name assertion runs against what this actually emits rather
     * than against a copy that can drift from it. A stale fixture fails here.
     */
    /**
     * A grouped parent is a container: WC_Product_Grouped::is_purchasable()
     * returns false unconditionally, and the CHILDREN are what get bought.
     * Asking the parent hid the button on every ordinary grouped product
     * while the supported-types list said grouped was supported.
     */
    private static function testAGroupedProductIsJudgedByItsChildren(): void
    {
        self::reset();
        $GLOBALS['__twoinc_test_is_singular'] = true;
        update_option(
            'woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings',
            self::optedInSettings()
        );

        // The parent, exactly as core models one: never purchasable itself.
        $GLOBALS['__twoinc_test_product'] = new StubProduct(false, true, 'grouped');

        $GLOBALS['__twoinc_test_children'] = [11, 12];
        $GLOBALS['__twoinc_test_products'] = [
            11 => new StubProduct(false, true),
            12 => new StubProduct(true, true),
        ];
        TinyAssert::same(
            true,
            strpos(self::renderedMarkup(), 'twoinc-product-button') !== false,
            'one buyable child is enough, even though the parent never is'
        );

        $GLOBALS['__twoinc_test_products'] = [
            11 => new StubProduct(true, false),
            12 => new StubProduct(false, true),
        ];
        TinyAssert::same(
            '',
            self::renderedMarkup(),
            'and nothing buyable among them renders no button'
        );

        unset($GLOBALS['__twoinc_test_children'], $GLOBALS['__twoinc_test_products']);
        delete_option('woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings');
        unset($GLOBALS['__twoinc_test_is_singular']);
    }

    /**
     * The marker has to be consumed even at a checkout where this method is
     * not offered, or the buyer picks another one, and a later reload of the
     * same URL — by which time the cart or address has made this method
     * available — preselects over that choice.
     */
    private static function testTheMarkerIsConsumedEvenWhereTheMethodIsNotOffered(): void
    {
        self::reset();
        StubScripts::reset();
        // Not opted in, and no usable key: the gateway is nowhere near active.
        delete_option('woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings');
        $_GET[WC_Twoinc_Product_Button::TRIGGER_FIELD] = '1';

        WC_Twoinc_Product_Button::consume_marker_on_checkout();

        $inline = StubScripts::inlineFor('twoinc-buy-now-consume');
        TinyAssert::same(
            1,
            count($inline),
            'the marker is still consumed, because it never depended on the gateway'
        );
        TinyAssert::same(
            true,
            strpos($inline[0], 'replaceState') !== false
                && strpos($inline[0], WC_Twoinc_Product_Button::TRIGGER_FIELD) !== false,
            'and what it consumes is this feature\'s own arg'
        );

        // A checkout nobody was handed off to rewrites nothing.
        StubScripts::reset();
        unset($_GET[WC_Twoinc_Product_Button::TRIGGER_FIELD]);
        WC_Twoinc_Product_Button::consume_marker_on_checkout();
        TinyAssert::same(
            0,
            StubScripts::handles(),
            'and an ordinary checkout visit rewrites no history'
        );
    }

    private static function testTheMarkCarriesTheBrandAndTheTextIsOnlyTheFragment(): void
    {
        self::reset();
        $GLOBALS['__twoinc_test_is_singular'] = true;
        update_option(
            'woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings',
            self::optedInSettings()
        );
        $brand = (string) WC_Twoinc_Brand::get('product_name');

        $html = self::renderedMarkup();

        TinyAssert::same(
            true,
            strpos($html, '>Buy with</span>') !== false,
            'the visible text is the fragment alone, so the brand is not said twice'
        );
        TinyAssert::same(
            true,
            strpos($html, 'alt="' . $brand . '"') !== false,
            'and the mark carries the brand, which is what keeps it in the accessible name'
        );
        TinyAssert::same(
            false,
            strpos($html, 'aria-hidden') !== false,
            'the mark is not decorative: it is the only thing naming the brand now'
        );

        self::assertFixtureMatches('product-button-with-mark.html', $html);

        delete_option('woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings');
        unset($GLOBALS['__twoinc_test_is_singular']);
    }

    /**
     * A brand shipping no mark keeps the name as visible text. No storefront
     * may end up with a purchase control that names no brand.
     */
    private static function testABrandWithNoMarkKeepsTheNameAsText(): void
    {
        self::reset();
        $GLOBALS['__twoinc_test_is_singular'] = true;
        update_option(
            'woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings',
            self::optedInSettings()
        );

        $config = WC_Twoinc_Brand::config();
        $original = $config;
        unset($config['logo_url']);
        $cache = new ReflectionProperty(WC_Twoinc_Brand::class, 'config');
        $cache->setAccessible(true);
        $cache->setValue(null, $config);

        $html = self::renderedMarkup();
        $brand = (string) WC_Twoinc_Brand::get('product_name');

        $cache->setValue(null, $original);

        TinyAssert::same(
            true,
            strpos($html, '>Buy with ' . $brand . '</span>') !== false,
            'the visible text names the brand when there is no mark to do it'
        );
        TinyAssert::same(false, strpos($html, '<img') !== false, 'and there is no mark');

        self::assertFixtureMatches('product-button-without-mark.html', $html);

        delete_option('woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings');
        unset($GLOBALS['__twoinc_test_is_singular']);
    }

    /**
     * Core applies this filter from two places: after an add, passing the
     * product, and from WC_Frontend_Scripts on ordinary page loads to build
     * the ajax script's cart_url, passing null.
     *
     * The second one matters because the marker lives in the query string, so
     * it is present on the checkout this redirects to AND on the product page
     * a failed add leaves the buyer on. Acting there would write a payment
     * choice into the session with nothing added, and hand the ajax script
     * this checkout URL as its cart link.
     */
    private static function testTheFilterOnlyActsWhenSomethingWasActuallyAdded(): void
    {
        self::reset();
        update_option(
            'woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings',
            self::optedInSettings()
        );
        // The marker is in the URL, as it is on every page this feature sends
        // the buyer to.
        $_REQUEST[WC_Twoinc_Product_Button::TRIGGER_FIELD] = '1';

        $cartUrl = WC_Twoinc_Product_Button::redirect_after_add('https://shop.example/cart/', null);

        TinyAssert::same(
            'https://shop.example/cart/',
            $cartUrl,
            'the ajax script keeps its own cart url; nothing was added'
        );
        TinyAssert::same(
            null,
            WC()->session->get('chosen_payment_method'),
            'and no payment choice is written on a plain page render'
        );

        delete_option('woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings');
    }

    /**
     * The session key that makes classic preselect is the SAME key the
     * surcharge is gated on, and that gate asks whether this gateway is
     * chosen, not whether it is available. A product page cannot know the
     * minimum order value or the buyer country, so the button can name a
     * method this checkout does not offer, and the surcharge would then land
     * on a basket being paid through another gateway.
     */
    private static function testAnUnavailableMethodDoesNotStayChosenAndCarryItsSurcharge(): void
    {
        $id = WC_Twoinc_Brand::get('gateway_id');

        // Offered here: the buyer's preselection stands.
        self::reset();
        $_GET[WC_Twoinc_Product_Button::TRIGGER_FIELD] = '1';
        WC()->session->set('chosen_payment_method', $id);
        $GLOBALS['__twoinc_test_available_gateways'] = [$id => new stdClass()];
        WC_Twoinc_Product_Button::consume_marker_on_checkout();
        TinyAssert::same(
            $id,
            WC()->session->get('chosen_payment_method'),
            'a method this checkout offers stays chosen'
        );

        // Filtered out here — below the minimum, unsupported country, whatever
        // the cart-time gate was. The choice has to be taken back.
        self::reset();
        $_GET[WC_Twoinc_Product_Button::TRIGGER_FIELD] = '1';
        WC()->session->set('chosen_payment_method', $id);
        $GLOBALS['__twoinc_test_available_gateways'] = ['cod' => new stdClass()];
        WC_Twoinc_Product_Button::consume_marker_on_checkout();
        TinyAssert::same(
            '',
            WC()->session->get('chosen_payment_method'),
            'a method this checkout does not offer stops being chosen, so no surcharge follows it'
        );

        // Somebody else's choice is never blanked.
        self::reset();
        $_GET[WC_Twoinc_Product_Button::TRIGGER_FIELD] = '1';
        WC()->session->set('chosen_payment_method', 'cod');
        $GLOBALS['__twoinc_test_available_gateways'] = ['bacs' => new stdClass()];
        WC_Twoinc_Product_Button::consume_marker_on_checkout();
        TinyAssert::same(
            'cod',
            WC()->session->get('chosen_payment_method'),
            'another gateway\'s choice is left alone even when it is unavailable'
        );

        unset($GLOBALS['__twoinc_test_available_gateways'], $_GET[WC_Twoinc_Product_Button::TRIGGER_FIELD]);
    }

    /**
     * Keeps the Jest fixtures honest, in the only order that can actually fail.
     *
     * Writing the file and then comparing against what was just written is a
     * comparison that cannot fail. The two suites run in separate checkouts,
     * so a renderer change would leave the PHP job silently regenerating while
     * Jest asserted the stale committed markup, and both would be green with
     * the alternative text gone.
     *
     * So this compares against the COMMITTED copy and fails on a mismatch.
     * Regenerating is a separate, deliberate act:
     *
     *     TWOINC_UPDATE_FIXTURES=1 php tests/unit/run.php
     */
    private static function assertFixtureMatches(string $name, string $html): void
    {
        $path = dirname(__DIR__) . '/js/fixtures/' . $name;

        if (getenv('TWOINC_UPDATE_FIXTURES')) {
            file_put_contents($path, $html);
        }

        $committed = is_file($path) ? (string) file_get_contents($path) : '';

        TinyAssert::same(
            $html,
            $committed,
            $name . ' is stale; regenerate with TWOINC_UPDATE_FIXTURES=1 php tests/unit/run.php'
        );
    }

    private static function testAnExternalProductRendersNoButton(): void
    {
        self::reset();
        $GLOBALS['__twoinc_test_is_singular'] = true;
        update_option(
            'woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings',
            self::optedInSettings()
        );

        foreach (['external', 'subscription', 'booking'] as $type) {
            $GLOBALS['__twoinc_test_product'] = new StubProduct(true, true, $type);
            TinyAssert::same(
                '',
                self::renderedMarkup(),
                'a ' . $type . ' product renders no button'
            );
        }

        foreach (['simple', 'variable', 'grouped'] as $type) {
            $GLOBALS['__twoinc_test_product'] = new StubProduct(true, true, $type);
            // A grouped parent is never purchasable itself, so its buyable
            // child is what makes the form worth a button.
            $GLOBALS['__twoinc_test_children'] = 'grouped' === $type ? [11] : [];
            $GLOBALS['__twoinc_test_products'] = ['grouped' === $type ? 11 : 0 => new StubProduct()];
            TinyAssert::same(
                true,
                strpos(self::renderedMarkup(), 'twoinc-product-button') !== false,
                'a ' . $type . ' product does render one'
            );
        }
        unset($GLOBALS['__twoinc_test_children'], $GLOBALS['__twoinc_test_products']);

        delete_option('woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings');
        unset($GLOBALS['__twoinc_test_is_singular']);
    }

    /**
     * Blocks has no server-side preselect, so its tile reads the same session
     * key. It must follow the button, and must stop the moment the buyer
     * chooses something else.
     */
    /**
     * Nothing is stored, so there is nothing to outlive the checkout it was
     * meant for. The tile reads the request it is rendering.
     */
    private static function testTheBlocksPreselectIsCarriedByTheDestinationNotStoredState(): void
    {
        self::reset();
        unset($_GET[WC_Twoinc_Product_Button::TRIGGER_FIELD]);

        TinyAssert::same(
            false,
            WC_Twoinc_Product_Button::should_preselect_blocks(),
            'an ordinary checkout visit preselects nothing'
        );

        // Core's own key being set is NOT the signal: it persists across
        // checkouts by design, so reading it would let an abandoned checkout
        // preselect an unrelated later one.
        WC()->session->set('chosen_payment_method', WC_Twoinc_Brand::get('gateway_id'));
        TinyAssert::same(
            false,
            WC_Twoinc_Product_Button::should_preselect_blocks(),
            'and a method left over from an earlier checkout does not either'
        );

        $_GET[WC_Twoinc_Product_Button::TRIGGER_FIELD] = '1';
        TinyAssert::same(
            true,
            WC_Twoinc_Product_Button::should_preselect_blocks(),
            'only the checkout this feature sent the buyer to does'
        );
        unset($_GET[WC_Twoinc_Product_Button::TRIGGER_FIELD]);
    }

    /** The destination is where the intent lives, so it has to carry it. */
    private static function testTheRedirectCarriesTheIntentToTheCheckout(): void
    {
        self::reset();
        update_option(
            'woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings',
            self::optedInSettings()
        );
        $_REQUEST[WC_Twoinc_Product_Button::TRIGGER_FIELD] = '1';

        $url = WC_Twoinc_Product_Button::redirect_after_add('https://shop.example/cart/', new StubProduct());

        TinyAssert::same(
            true,
            strpos($url, 'https://shop.example/checkout/') === 0,
            'the buyer lands on checkout'
        );
        TinyAssert::same(
            true,
            strpos($url, WC_Twoinc_Product_Button::TRIGGER_FIELD . '=1') !== false,
            'and the destination says so, rather than anything being stored'
        );

        delete_option('woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings');
    }
}

BrandConfigSpec::runAll();
AnchorOnlyHtmlSpec::runAll();
SubtitleSaveValidationSpec::runAll();
CaptureMemorySpec::runAll();
ProductPromoSpec::runAll();
ProductButtonSpec::runAll();
OrderPostprocessingSpec::runAll();
TaxCodeSpec::runAll();
TaxCodeAdminSpec::runAll();
EnvironmentOptionsSpec::runAll();
AllowedFieldsSpec::runAll();
OrderTermWireSpec::runAll();
PendingRecoverySpec::runAll();
BuyerPhoneSpec::runAll();
StoreApiCompanySpec::runAll();
WcAjaxSessionSpec::runAll();
print("All tests passed.\n");
