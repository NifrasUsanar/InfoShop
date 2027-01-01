import React from 'react';
import { Card, CardContent, Typography, Box } from '@mui/material';
import { IconBuildingStore, IconCategory, IconFolder, IconTag } from '@tabler/icons-react';

export default function CollectionItem({ collection, onClick, hasChildren = false }) {

    const getIcon = (type) => {
        switch (type) {
            case 'category': return <IconCategory size={32} stroke={1.7} color="#1976d2" />;
            case 'brand': return <IconBuildingStore size={32} stroke={1.7} color="#9c27b0" />;
            case 'tag': return <IconTag size={32} stroke={1.7} color="#757575" />;
            default: return <IconFolder size={32} stroke={1.7} color="currentColor" />;
        }
    };

    const getColor = (type) => {
        switch (type) {
            case 'category': return 'primary.light';
            case 'brand': return 'secondary.light';
            case 'tag': return 'grey.200';
            default: return 'grey.100';
        }
    };

    return (
        <Card
            sx={{
                height: '100%',
                cursor: 'pointer',
                transition: 'transform 0.2s, box-shadow 0.2s',
                '&:hover': {
                    transform: 'translateY(-4px)',
                    boxShadow: 4
                },
                backgroundColor: 'background.paper',
                position: 'relative'
            }}
            onClick={() => onClick(collection)}
        >
            {/* Parent Category Indicator */}
            {hasChildren && (
                <Box
                    sx={{
                        position: 'absolute',
                        top: 8,
                        right: 8,
                        backgroundColor: 'primary.main',
                        color: 'white',
                        borderRadius: '50%',
                        padding: '6px',
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'center',
                        boxShadow: '0 2px 4px rgba(0, 0, 0, 0.2)'
                    }}
                >
                    <IconFolder size={18} stroke={1.8} />
                </Box>
            )}
            <CardContent sx={{
                display: 'flex',
                flexDirection: 'column',
                alignItems: 'center',
                justifyContent: 'center',
                height: '100%',
                p: 2
            }}>
                <Box sx={{
                    mb: 2,
                    p: 2,
                    borderRadius: '50%',
                    backgroundColor: getColor(collection.collection_type),
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'center'
                }}>
                    {getIcon(collection.collection_type)}
                </Box>

                <Typography variant="body1" component="div" align="center" noWrap sx={{ width: '100%', fontWeight: 'bold' }}>
                    {collection.name}
                </Typography>

                <Typography variant="caption" color="text.secondary" sx={{ textTransform: 'capitalize' }}>
                    {collection.collection_type}
                </Typography>
            </CardContent>
        </Card>
    );
}
