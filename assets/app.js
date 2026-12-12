import './styles/app.css';
import { startStimulusApp } from '@symfony/stimulus-bundle';
import TableFilterController from './controllers/table_filter_controller.js';
import ModalController from './controllers/modal_controller.js';
import DashboardController from './controllers/dashboard_controller.js';
import DateRangeController from './controllers/date_range_controller.js';
import ModuleFindingController from './controllers/module_finding_controller.js';
import AutoSubmitController from './controllers/auto_submit_controller.js';

const app = startStimulusApp();
app.register('table-filter', TableFilterController);
app.register('modal', ModalController);
app.register('dashboard', DashboardController);
app.register('date-range', DateRangeController);
app.register('module-finding', ModuleFindingController);
app.register('auto-submit', AutoSubmitController);
