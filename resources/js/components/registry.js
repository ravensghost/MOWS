// resources/js/components/registry.js
import Alpine from '../third-party/alpineHelper';

// 1. Components
import ajaxForm from './ajaxForm';
import authModalSecurity from './authModalSecurity';
import autoSave from './autoSave';
import colourPicker from './colourPicker';
import deleteAction from './deleteAction';
import folioEdit from './folioEdit';
import thematicBindingCard from './thematicBindingCard';
import volumeReview from './volumeReview';

// 2. Managers
import accessClearanceRoleManager from '../managers/accessClearanceRoleManager';
import accountSecurityManager from '../managers/accountSecurityManager';
import assetManager from '../managers/assetManager';
import bookBuilderManager from '../managers/bookBuilderManager';
import bulletinManager from '../managers/bulletinManager';
import candidatePetitionManager from '../managers/candidatePetitionManager';
import chronologicalRegisterManager from '../managers/chronologicalRegisterManager';
import compendiumExporterManager from '../managers/compendiumExporterManager';
import configurationManager from '../managers/configurationManager';
import contentReportManager from '../managers/contentReportManager';
import distinctionManager from '../managers/distinctionManager';
import divisionManager from '../managers/divisionManager';
import encyclopediaCodexManager from '../managers/encyclopediaCodexManager';
import featurePackManager from '../managers/featurePackManager';
import insigniaManager from '../managers/insigniaManager';
import lexiconCodexManager from '../managers/lexiconCodexManager';
import lineageCatalogueManager from '../managers/lineageCatalogueManager';
import metadataManager from '../managers/metadataManager';
import personaPortraitManager from '../managers/personaPortraitManager';
import publicationManager from '../managers/publicationManager';
import schematicAtlasManager from '../managers/schematicAtlasManager';
import setupWizardManager from '../managers/setupWizardManager';
import tableOfContentParametersManager from '../managers/tableOfContentParametersManager';
import tableOfContentsManager from '../managers/tableOfContentsManager';
import thematicBindingManager from '../managers/thematicBindingManager';
import userAvailabilityManager from '../managers/userAvailabilityManager';

// 3. Third-Party Component Helpers
import dropzoneHelper from '../third-party/dropzoneHelper';
import sortableHelper from '../third-party/sortableHelper';
import sweetalert2Helper from '../third-party/sweetalert2Helper';
import tiptapHelper from '../third-party/tiptapHelper';

// Register Components (1:1 with filename)
Alpine.data('ajaxForm', ajaxForm);
Alpine.data('authModalSecurity', authModalSecurity);
Alpine.data('autoSave', autoSave);
Alpine.data('colourPicker', colourPicker);
Alpine.data('deleteAction', deleteAction);
Alpine.data('folioEdit', folioEdit);
Alpine.data('thematicBindingCard', thematicBindingCard);
Alpine.data('volumeReview', volumeReview);

// Register Managers (1:1 with filename)
Alpine.data('accessClearanceRoleManager', accessClearanceRoleManager);
Alpine.data('accountSecurityManager', accountSecurityManager);
Alpine.data('assetManager', assetManager);
Alpine.data('bookBuilderManager', bookBuilderManager);
Alpine.data('bulletinManager', bulletinManager);
Alpine.data('candidatePetitionManager', candidatePetitionManager);
Alpine.data('chronologicalRegisterManager', chronologicalRegisterManager);
Alpine.data('compendiumExporterManager', compendiumExporterManager);
Alpine.data('configurationManager', configurationManager);
Alpine.data('contentReportManager', contentReportManager);
Alpine.data('distinctionManager', distinctionManager);
Alpine.data('divisionManager', divisionManager);
Alpine.data('encyclopediaCodexManager', encyclopediaCodexManager);
Alpine.data('featurePackManager', featurePackManager);
Alpine.data('insigniaManager', insigniaManager);
Alpine.data('lexiconCodexManager', lexiconCodexManager);
Alpine.data('lineageCatalogueManager', lineageCatalogueManager);
Alpine.data('metadataManager', metadataManager);
Alpine.data('personaPortraitManager', personaPortraitManager);
Alpine.data('publicationManager', publicationManager);
Alpine.data('schematicAtlasManager', schematicAtlasManager);
Alpine.data('setupWizardManager', setupWizardManager);
Alpine.data('tableOfContentParametersManager', tableOfContentParametersManager);
Alpine.data('tableOfContentsManager', tableOfContentsManager);
Alpine.data('thematicBindingManager', thematicBindingManager);
Alpine.data('userAvailabilityManager', userAvailabilityManager);

// Register Third-Party Component Helpers (1:1 with filename)
Alpine.data('dropzoneHelper', dropzoneHelper);
Alpine.data('sortableHelper', sortableHelper);
Alpine.data('sweetalert2Helper', sweetalert2Helper);
Alpine.data('tiptapHelper', tiptapHelper);

// Initialise Alpine
Alpine.start();