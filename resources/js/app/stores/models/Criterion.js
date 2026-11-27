import Model from '../Model';

export default class Criterion extends Model {
    static repository_name = 'criteria';

    get requirement() {
        return this.constructor.repository('requirements').find(this.requirement_id);
    }
}
