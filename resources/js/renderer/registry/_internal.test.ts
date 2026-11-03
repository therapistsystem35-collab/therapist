import { describeRegistry } from '../testing/contract';
import { registry } from './_internal';

describeRegistry('_internal', registry, 'page');
describeRegistry('_internal', registry, 'mail');
describeRegistry('_internal', registry, 'pdf');
