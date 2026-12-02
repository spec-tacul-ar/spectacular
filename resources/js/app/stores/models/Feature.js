import Model from '../Model';

export default class Feature extends Model {
    static repository_name = 'features';

    get comments() {
        return this.constructor.repository('comments').collection.where('commentable_type', 'feature').where('commentable_id', this.id);
    }
    set comments(comments) {
        this.constructor.repository('comments').saveMany(comments);
    }

    get has_criteria () {
        return this.requirements.some(requirement => requirement.has_criteria);
    }

    get is_filtered() {
        const filters = this.project.filters;

        if (filters.has_features && filters.features.includes(this.id) === filters.exclude_features) {
            return true;
        }

        return filters.hide_empty_features
            && this.requirements.isNotEmpty()
            && this.requirements.every(requirement => requirement.is_filtered);
    }

    get project() {
        return this.constructor.repository('projects').find(this.project_id);
    }

    get requirements() {
        return this.constructor.repository('requirements').collection.where('feature_id', this.id);
    }
    set requirements(requirements) {
        this.constructor.repository('requirements').saveMany(requirements);
    }
    onDelete() {
        this.constructor.repository('requirements').deleteMany(this.requirements.pluck('id').all());
        const comment_ids = this.comments.pluck('id').toArray();

        this.constructor.repository('comments').deleteMany(comment_ids);
    }
}
