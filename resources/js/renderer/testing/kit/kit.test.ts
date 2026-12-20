import { describeRegistry } from '../contract';
import { kitRegistries } from './registry';

describeRegistry('_kit', kitRegistries.page, 'page');
describeRegistry('_kit', kitRegistries.mail, 'mail');
describeRegistry('_kit', kitRegistries.pdf, 'pdf');
