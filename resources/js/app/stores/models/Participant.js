import Model from '@/stores/Model';

export default class Participant extends Model {
    static repository_name = 'participants';

    get project() {
        return this.constructor.repository('projects').find(this.project_id);
    }

    get role_name() {
        return {
            owner: 'Owner',
            editor: 'Editor',
            follower: 'Follower',
            viewer: 'Viewer'
        }[this.role];
    }
}
